<?php

use PHPUnit\Framework\TestCase;

class WebhookTest extends TestCase
{
    protected function setUp(): void
    {
        Configuration::$values = [];
    }

    public function testParseHeadersAcceptsValidLines()
    {
        $errors = [];
        $headers = Webhook::parseHeaders("Authorization: Bearer abc\r\nHost: api.example.com\n\nX-Api-Key:123", $errors);

        $this->assertSame(['Authorization: Bearer abc', 'Host: api.example.com', 'X-Api-Key: 123'], $headers);
        $this->assertSame([], $errors);
    }

    public function testParseHeadersRejectsInvalidAndForbiddenLines()
    {
        $errors = [];
        Webhook::parseHeaders("Bad Header: x\nContent-Length: 5\nX-Ok: 1", $errors);

        $this->assertCount(2, $errors);
    }

    public function testParseHeadersRejectsControlCharacters()
    {
        $errors = [];
        Webhook::parseHeaders("X-A: a\x01b", $errors);

        $this->assertCount(1, $errors);
    }

    public function testParseHeadersUnderstandsHtmlLineBreaks()
    {
        $this->assertSame(['X-A: 1', 'X-B: 2'], Webhook::parseHeaders('X-A: 1<br />X-B: 2'));
    }

    public function testEffectiveHeadersMergeOverrideAndRemove()
    {
        Configuration::$values['PS_WEBHOOKS_HEADERS'] = "X-Api-Key: global\nX-Env: prod\nAccept: text/plain";

        $this->assertSame(
            ['x-api-key: mine', 'Accept: text/plain', 'Host: a.b'],
            Webhook::getEffectiveHeaders("x-api-key: mine\nX-Env:\nHost: a.b")
        );
        $this->assertSame(
            ['X-Api-Key: global', 'X-Env: prod', 'Accept: text/plain'],
            Webhook::getEffectiveHeaders(null)
        );
    }

    public function testReplacePlaceholders()
    {
        $vars = ['shop_url' => 'https://shop.test', 'entity_id' => 12];

        $this->assertSame('Url: https://shop.test/12', Webhook::replacePlaceholders('Url: {{shop_url}}/{{ entity_id }}', $vars));
        $this->assertSame('{{unknown}}', Webhook::replacePlaceholders('{{unknown}}', $vars));
    }

    public function testSanitizeRequestUrlRemovesSecrets()
    {
        $url = 'https://shop.test/admin123abc/index.php?controller=AdminCustomers&id_customer=14&updatecustomer&token=abc&_token=def&ws_key=KEY';

        $this->assertSame(
            'https://shop.test/admin/index.php?controller=AdminCustomers&id_customer=14&updatecustomer=',
            Webhook::sanitizeRequestUrl($url, '/var/www/admin123abc')
        );
        $this->assertSame('http://shop.test:8080/en/cart', Webhook::sanitizeRequestUrl('http://shop.test:8080/en/cart'));
        $this->assertSame('', Webhook::sanitizeRequestUrl('not a url'));
    }

    public function testNormalizeList()
    {
        $this->assertSame('update,add', Webhook::normalizeList(['Update', ' add', 'add'], true));
        $this->assertSame('Product,Order', Webhook::normalizeList('Product, Order;Product'));
    }

    public function testParseHook()
    {
        $this->assertSame(['product', 'add'], Webhook::parseHook('ProductAdd'));
        $this->assertSame(['orderdetail', 'delete'], Webhook::parseHook('actionObjectOrderDetailDeleteAfter'));
        $this->assertSame(['address', 'update'], Webhook::parseHook('AddressUpdate'));
        $this->assertSame([null, null], Webhook::parseHook('Foo'));
    }

    public function testHookNamesCoverEveryActionAndEntity()
    {
        $webhook = new Webhook();
        $webhook->action = 'add, Update';
        $webhook->entity = 'Product, Order';

        $this->assertSame([
            'actionObjectProductAddAfter',
            'actionObjectProductUpdateAfter',
            'actionObjectOrderAddAfter',
            'actionObjectOrderUpdateAfter',
        ], $webhook->getHookNames());
    }

    public function testFieldValidation()
    {
        $webhook = new Webhook();

        $this->assertTrue($webhook->validateField('action', 'add,update'));
        $this->assertNotSame(true, $webhook->validateField('action', 'add,remove'));
        $this->assertNotSame(true, $webhook->validateField('action', ''));
        $this->assertTrue($webhook->validateField('timeout', ''));
        $this->assertTrue($webhook->validateField('timeout', '30'));
        $this->assertNotSame(true, $webhook->validateField('timeout', 'abc'));
    }
}
