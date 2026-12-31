<?php

use ApiPlatform\Metadata\ApiResource;
use ExpertoPrestaShop\Webhooks\ApiPlatform\Resources\IksirConfiguration;
use ExpertoPrestaShop\Webhooks\Iksir\IksirConfigurationStore;
use ExpertoPrestaShop\Webhooks\Iksir\InvalidIksirConfigurationException;
use PHPUnit\Framework\TestCase;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSGet;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSUpdate;

class IksirConfigurationTest extends TestCase
{
    const KEY = 'iks_abc_secret';
    const ORDERS = 'https://iksir.test/integrations/12/inbound/order/';
    const CLIENTS = 'https://iksir.test/integrations/12/inbound/client/';

    private $module;
    private $store;

    protected function setUp(): void
    {
        Configuration::$values = [];
        Db::reset();
        $this->module = new FakeWebhooksModule();
        $this->store = new IksirConfigurationStore($this->module);
    }

    private static function orders(array $changes = [])
    {
        return $changes + ['url' => self::ORDERS, 'entities' => ['Order'], 'actions' => ['add', 'update']];
    }

    private static function clients()
    {
        return ['url' => self::CLIENTS, 'entities' => ['Customer', 'Address'], 'actions' => ['add']];
    }

    private static function addManual()
    {
        $webhook = new Webhook();
        $webhook->url = self::ORDERS;
        $webhook->entity = 'Order';
        $webhook->action = 'add';
        $webhook->headers = 'X-Api-Key: manual';
        $webhook->add();

        return $webhook->id;
    }

    public function testReadIsEmptyBeforeTheFirstConfiguration()
    {
        $this->assertSame(
            ['connectionId' => '12', 'apiKeyDefined' => false, 'moduleVersion' => '1.4.1', 'webhooks' => []],
            $this->store->read('12')
        );
    }

    public function testWriteThenReadWithoutTheApiKey()
    {
        $this->store->replace('12', self::KEY, [self::orders(['headers' => ['X-Env' => 'dev']])]);
        $config = $this->store->read('12');

        $this->assertTrue($config['apiKeyDefined']);
        $this->assertSame([[
            'url' => self::ORDERS,
            'entities' => ['Order'],
            'actions' => ['add', 'update'],
            'active' => true,
            'headers' => ['X-Api-Key' => '***', 'X-Env' => '***'],
        ]], $config['webhooks']);
        $this->assertStringNotContainsString(self::KEY, json_encode($config));

        $row = reset(Db::$rows);
        $this->assertSame("X-Api-Key: iks_abc_secret\nX-Env: dev", $row['headers']);
        $this->assertSame(['actionObjectOrderAddAfter', 'actionObjectOrderUpdateAfter'], $this->module->hooks);
    }

    public function testSameConfigurationTwiceChangesNothing()
    {
        $this->store->replace('12', self::KEY, [self::orders(), self::clients()]);
        $rows = Db::$rows;
        // Same content, written differently
        $this->store->replace('12', self::KEY, [
            ['url' => self::CLIENTS, 'entities' => ['address', 'customer'], 'actions' => ['ADD']],
            self::orders(['actions' => ['update', 'add']]),
        ]);

        $this->assertSame($rows, Db::$rows);
    }

    public function testReplaceRemovesUpdatesAndAdds()
    {
        $this->store->replace('12', self::KEY, [self::orders(), self::clients()]);
        $id = array_key_first(Db::$rows);
        $this->store->replace('12', 'iks_new', [self::orders(['active' => false])]);

        $this->assertSame([$id], array_keys(Db::$rows));
        $this->assertSame('X-Api-Key: iks_new', Db::$rows[$id]['headers']);
        $this->assertFalse(Db::$rows[$id]['active']);
        $this->assertSame(['actionObjectOrderAddAfter', 'actionObjectOrderUpdateAfter'], $this->module->hooks);
    }

    public function testManualAndOtherConnectionWebhooksAreKept()
    {
        $manual = self::addManual();
        $this->store->replace('99', 'iks_other', [self::clients()]);
        $before = Db::$rows;

        $this->store->replace('12', self::KEY, [self::orders()]);
        $this->store->replace('12', self::KEY, []);

        $this->assertSame($before, Db::$rows);
        $this->assertArrayHasKey($manual, Db::$rows);
        $this->assertSame([], $this->store->read('12')['webhooks']);
        $this->assertCount(1, $this->store->read('99')['webhooks']);
        // The manual webhook still needs this hook, nobody needs the other one
        $this->assertContains('actionObjectOrderAddAfter', $this->module->hooks);
        $this->assertNotContains('actionObjectOrderUpdateAfter', $this->module->hooks);
    }

    /**
     * @dataProvider invalidConfigurations
     */
    public function testInvalidConfigurationChangesNothing($apiKey, $webhooks)
    {
        $this->store->replace('12', self::KEY, [self::orders()]);
        $rows = Db::$rows;

        try {
            $this->store->replace('12', $apiKey, $webhooks);
            $this->fail('The configuration should be refused.');
        } catch (InvalidIksirConfigurationException $e) {
            $this->assertSame($rows, Db::$rows);
        }
    }

    public static function invalidConfigurations()
    {
        return [
            'no key' => [null, []],
            'header injection in the key' => ["a\nX-Evil: 1", []],
            'no list' => [self::KEY, null],
            'not an object' => [self::KEY, ['x']],
            'second webhook invalid' => [self::KEY, [self::clients(), self::orders(['url' => 'ftp://iksir.test/'])]],
            'URL too long' => [self::KEY, [self::orders(['url' => self::ORDERS . str_repeat('a', 200)])]],
            'unknown entity' => [self::KEY, [self::orders(['entities' => ['Nope']])]],
            'no entity' => [self::KEY, [self::orders(['entities' => []])]],
            'unknown action' => [self::KEY, [self::orders(['actions' => ['remove']])]],
            'active is not a boolean' => [self::KEY, [self::orders(['active' => 'no'])]],
            'header injection' => [self::KEY, [self::orders(['headers' => ['X-A' => "1\nX-B: 2"]])]],
            'key sent as a header' => [self::KEY, [self::orders(['headers' => ['x-api-key' => 'other']])]],
            'duplicate' => [self::KEY, [self::orders(), self::orders(['active' => false])]],
        ];
    }

    /**
     * PrestaShop refuses (403) a client that has none of the scopes of the operation:
     * an operation without scopes would be open to every API client.
     */
    public function testEveryOperationRequiresAScope()
    {
        require_once __DIR__ . '/stubs/api_platform.php';
        $attributes = (new ReflectionClass(IksirConfiguration::class))->getAttributes(ApiResource::class);
        $resource = $attributes[0]->newInstance()->args;

        $scopes = [];
        foreach ($resource['operations'] as $operation) {
            $scopes[get_class($operation)] = $operation->args['scopes'];
        }

        $this->assertSame([
            CQRSGet::class => ['ps_webhooks_read', 'module_read'],
            CQRSUpdate::class => ['ps_webhooks_write', 'module_write'],
        ], $scopes);
        $this->assertSame([InvalidIksirConfigurationException::class => 422], $resource['exceptionToStatus']);
    }

    /**
     * API Platform includes every file of this folder: an index.php (redirect + exit) would stop the Admin API.
     */
    public function testNoIndexFileAmongTheResources()
    {
        $this->assertFileDoesNotExist(__DIR__ . '/../src/ApiPlatform/Resources/index.php');
    }
}
