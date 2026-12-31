<?php
/**
 * PrestaShop Webhooks
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License (AFL 3.0)
 * that is bundled with this package in the file docs/licenses/LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/afl-3.0.php
 *
 * @author    Experto PrestaShop <https://www.youtube.com/@ExpertoPrestaShop>
 * @copyright since 2009 Experto PrestaShop
 * @license   https://opensource.org/licenses/AFL-3.0  Academic Free License ("AFL") v. 3.0
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require dirname(__FILE__) . '/vendor/autoload.php';

class Ps_Webhooks extends Module
{
    /**
     * Webhooks module constructor
     */
    public function __construct()
    {
        $this->name = 'ps_webhooks';
        $this->author = 'Experto PrestaShop';
        $this->version = '1.4.1';
        $this->tab = 'others';
        $this->ps_versions_compliancy = ['min' => '1.7.0.0', 'max' => _PS_VERSION_];
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('PrestaShop Webhooks');
        $this->description = $this->l('Trigger real-time notifications on PrestaShop events attaching object data in JSON format to the request.');

        if (!function_exists('curl_init')) {
            $this->warning = $this->l('To be able to use this module, please activate cURL (PHP extension).');
        }
    }

    /**
     * Install the module and create the data table
     *
     * @return bool True if installation succeeded, false otherwise
     */
    public function install()
    {
        $this->installTab('AdminWebhooks', $this->l('Webhooks'));
        $this->installTab('AdminWebhookLogs', $this->l('Webhook logs'));

        $query = 'CREATE TABLE IF NOT EXISTS ' . _DB_PREFIX_ . 'webhook (
            `id_webhook` int(10) unsigned NOT NULL Key AUTO_INCREMENT,
            `action` varchar(30) NOT NULL,
            `entity` text NOT NULL,
            `description` text,
            `url` varchar(200) NOT NULL,
            `headers` text,
            `timeout` varchar(5) DEFAULT NULL,
            `max_retries` varchar(3) DEFAULT NULL,
            `active` tinyint(1) NOT NULL DEFAULT 1,
            `iksir_connection` varchar(64) DEFAULT NULL,
            KEY `iksir_connection` (`iksir_connection`)
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8;';
        Db::getInstance()->execute($query);
        self::createLogTable();
        WebhookLog::seedDefaults();
        Configuration::updateValue('PS_WEBHOOKS_SCHEMA', $this->version . '.1');

        return parent::install();
    }

    /**
     * Make sure the database schema and tabs match this version, even when the
     * upgrade script did not run (e.g. files replaced manually). Runs once per version.
     *
     * @return bool
     */
    public function ensureSchema()
    {
        $revision = $this->version . '.1';
        $previous = Configuration::get('PS_WEBHOOKS_SCHEMA');
        if (Configuration::get('PS_WEBHOOKS_SCHEMA') === $revision) {
            return true;
        }

        require_once dirname(__FILE__) . '/upgrade/upgrade-1.3.0.php';
        require_once dirname(__FILE__) . '/upgrade/upgrade-1.4.0.php';
        if (upgrade_module_1_3_0($this) && upgrade_module_1_4_0($this)) {
            // Logs are enabled by default (only forced the first time: keep the choice made since 1.3.0.2)
            if (version_compare((string) $previous, '1.3.0.2', '<')) {
                Configuration::updateValue('PS_WEBHOOKS_LOG_ENABLED', 1);
            }
            WebhookLog::seedDefaults();
            Configuration::updateValue('PS_WEBHOOKS_SCHEMA', $revision);

            return true;
        }

        return false;
    }

    /**
     * Create a back office tab under Advanced Parameters (if it does not exist)
     *
     * @param string $class_name Controller class name (without "Controller")
     * @param string $name Tab name
     * @return bool
     */
    public function installTab($class_name, $name)
    {
        if (Tab::getIdFromClassName($class_name)) {
            return true;
        }

        $tab = new Tab();
        $tab->class_name = $class_name;
        $tab->id_parent = Tab::getIdFromClassName('AdminAdvancedParameters');
        $tab->module = $this->name;
        foreach (Language::getLanguages(false) as $language) {
            $tab->name[$language['id_lang']] = $name;
        }

        return (bool) $tab->add();
    }

    /**
     * Create the table that stores the webhook delivery logs
     *
     * @return bool
     */
    public static function createLogTable()
    {
        return Db::getInstance()->execute('CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'webhook_log` (
            `id_webhook_log` int(10) unsigned NOT NULL AUTO_INCREMENT,
            `id_webhook` int(10) unsigned NOT NULL DEFAULT 0,
            `action` varchar(10) NOT NULL,
            `entity` varchar(100) NOT NULL,
            `url` varchar(500) NOT NULL,
            `test` tinyint(1) NOT NULL DEFAULT 0,
            `request_headers` text,
            `request_body` mediumtext,
            `http_code` int(5) NOT NULL DEFAULT 0,
            `response_body` text,
            `error` text,
            `duration` int(10) unsigned NOT NULL DEFAULT 0,
            `attempt` tinyint(3) unsigned NOT NULL DEFAULT 1,
            `id_origin` int(10) unsigned NOT NULL DEFAULT 0,
            `next_retry` datetime DEFAULT NULL,
            `date_add` datetime NOT NULL,
            PRIMARY KEY (`id_webhook_log`),
            KEY `date_add` (`date_add`),
            KEY `id_webhook` (`id_webhook`),
            KEY `next_retry` (`next_retry`)
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4;');
    }

    /**
     * Uninstall the module and remove the data table
     *
     * @return bool True if uninstallation succeeded, false otherwise
     */
    public function uninstall()
    {
        foreach (['AdminWebhooks', 'AdminWebhookLogs'] as $class_name) {
            $id_tab = Tab::getIdFromClassName($class_name);
            if ($id_tab) {
                $tab = new Tab($id_tab);
                $tab->delete();
            }
        }
        Db::getInstance()->execute('DROP TABLE IF EXISTS ' . _DB_PREFIX_ . 'webhook');
        Db::getInstance()->execute('DROP TABLE IF EXISTS ' . _DB_PREFIX_ . 'webhook_log');
        Configuration::deleteByName('PS_WEBHOOKS_LOG_ENABLED');
        Configuration::deleteByName('PS_WEBHOOKS_LOG_RETENTION');
        Configuration::deleteByName('PS_WEBHOOKS_SCHEMA');
        Configuration::deleteByName('PS_WEBHOOKS_TIMEOUT');
        foreach (WebhookLog::SETTINGS as $setting) {
            Configuration::deleteByName($setting);
        }

        return parent::uninstall();
    }

    /**
     * Redirect to the webhooks administration page
     *
     * @return string Redirection URL
     */
    public function getContent()
    {
        Tools::redirectAdmin($this->context->link->getAdminLink('AdminWebhooks'));
    }

    /**
     * Handle dynamic method calls
     *
     * @param string $name Name of the called method
     * @param array $params Parameters passed to the method
     * @return mixed Result of the call
     */
    public function __call($name, $params)
    {
        if (strpos($name, 'hookActionObject') !== false) {
            return $this->executeHook(str_replace(['hookActionObject', 'After'], '', $name), $params[0]);
        }
    }

    /**
     * Execute a hook and send data to the webhook
     *
     * @param string $hook_name Name of the hook to execute
     * @param array $params Hook parameters
     * @return void
     */
    public function executeHook($hook_name, $params)
    {
        $ids_webhooks = Webhook::getIdsByActionEntity($hook_name);
        if (!$ids_webhooks) {
            return;
        }

        $object = $params['object'];
        Hook::exec('actionObjectWebhookSendBefore', ['object' => $object]);

        // A webhook can listen to several actions and entities: send the ones that really happened
        list(, $action) = Webhook::parseHook($hook_name);
        $entity = get_class($object);

        foreach ($ids_webhooks as $id_webhook) {
            $webhook = new Webhook($id_webhook);
            self::executeUrl($webhook->url, $action, $entity, $object, false, $webhook->headers, (int) $id_webhook);
        }
    }

    /**
     * Send HTTP request to the specified URL to trigger the webhook
     *
     * @param string $url The target URL for the webhook
     * @param string $action The action performed (add, update, delete)
     * @param string $entity The type of entity concerned
     * @param object $object The object to send
     * @param bool $test If true, performs a connection test
     * @param string|null $headers Custom headers, one "Name: value" per line (e.g. Authorization, Host, X-Api-Key)
     * @param int $id_webhook Webhook ID (used to link the log entry)
     * @return int|bool HTTP code (0 if the connection failed) or false on error
     */
    public static function executeUrl($url, $action, $entity, $object, $test = false, $headers = null, $id_webhook = 0)
    {
        // Security: Validate that the entity is a valid class inheriting from ObjectModel
        if (!class_exists($entity) || !is_subclass_of($entity, 'ObjectModel')) {
            return false;
        }

        // Security: Filter sensitive data before sending
        $object_vars = get_object_vars($object);
        foreach (WebhookLog::getExcludedFields() as $field) {
            unset($object_vars[$field]);
        }

        $body = json_encode(['action' => $action, 'entity' => $entity, 'source' => self::getSourceInfo(), 'data' => $object_vars], JSON_PARTIAL_OUTPUT_ON_ERROR);

        $meta = [
            'id_webhook' => $id_webhook,
            'action' => $action,
            'entity' => $entity,
            'entity_id' => isset($object->id) ? (int) $object->id : '',
            'test' => $test,
        ];

        // Do not block the shop: send after the response, or through the queue (real events only)
        if (!$test && $id_webhook) {
            $mode = WebhookLog::getDeliveryMode();
            if ($mode === WebhookLog::DELIVERY_QUEUE && WebhookLog::isEnabled()) {
                WebhookLog::enqueue([
                    'id_webhook' => $id_webhook,
                    'action' => $action,
                    'entity' => $entity,
                    'url' => $url,
                    'request_headers' => WebhookLog::maskHeaders(Webhook::getEffectiveHeaders($headers)),
                    'request_body' => $body,
                ]);

                return 0;
            }
            if ($mode !== WebhookLog::DELIVERY_IMMEDIATE) {
                self::defer(function () use ($url, $body, $headers, $meta) {
                    self::sendRequest($url, $body, $headers, $meta);
                });

                return 0;
            }
        }

        return self::sendRequest($url, $body, $headers, $meta);
    }

    /**
     * Where the event comes from: the shop, the original host and the page that triggered it.
     * Sensitive query parameters are removed and the back office folder name is hidden.
     *
     * @return array
     */
    public static function getSourceInfo()
    {
        $cli = PHP_SAPI === 'cli';
        $host = !$cli && !empty($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : Tools::getShopDomain();
        $uri = !$cli && !empty($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';
        $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

        if ($cli) {
            $context = 'cli';
        } elseif (defined('_PS_ADMIN_DIR_')) {
            $context = 'admin';
        } elseif (strpos($uri, '/api/') !== false) {
            $context = 'webservice';
        } else {
            $context = 'front';
        }

        return [
            'shop_url' => Tools::getShopDomainSsl(true),
            'host' => $host,
            'request_url' => $uri === '' ? null : Webhook::sanitizeRequestUrl(
                ($https ? 'https://' : 'http://') . $host . $uri,
                defined('_PS_ADMIN_DIR_') ? basename(_PS_ADMIN_DIR_) : null
            ),
            'method' => $cli ? null : (isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : null),
            'context' => $context,
        ];
    }

    /** @var callable[] Requests waiting for the end of the current page */
    protected static $deferred = [];

    /** @var bool */
    protected static $shutdown_registered = false;

    /**
     * Run a job once the response has been sent to the visitor
     *
     * @param callable $job
     */
    public static function defer(callable $job)
    {
        self::$deferred[] = $job;
        if (!self::$shutdown_registered) {
            self::$shutdown_registered = true;
            register_shutdown_function([__CLASS__, 'runDeferred']);
        }
    }

    /**
     * Shutdown handler: close the connection with the visitor, then send the webhooks
     */
    public static function runDeferred()
    {
        if (function_exists('fastcgi_finish_request')) {
            @fastcgi_finish_request();
        }
        while ($job = array_shift(self::$deferred)) {
            try {
                $job();
            } catch (\Throwable $e) {
                // Never break the shop because of a webhook
            }
        }
    }

    /**
     * Values available as {{placeholders}} in header values
     *
     * @param array $meta Request metadata
     * @param string $body JSON body
     * @param int $attempt
     * @return array
     */
    public static function getPlaceholderValues(array $meta, $body, $attempt = 1)
    {
        $entity_id = isset($meta['entity_id']) ? $meta['entity_id'] : '';
        $decoded = json_decode((string) $body, true);
        if ($entity_id === '' || $entity_id === null) {
            $entity_id = isset($decoded['data']['id']) ? $decoded['data']['id'] : '';
        }
        $source = isset($decoded['source']) && is_array($decoded['source']) ? $decoded['source'] : [];

        return [
            'shop_url' => Tools::getShopDomainSsl(true),
            'shop_domain' => Tools::getShopDomain(),
            'shop_name' => (string) Configuration::get('PS_SHOP_NAME'),
            'host' => isset($source['host']) ? $source['host'] : '',
            'request_url' => isset($source['request_url']) ? $source['request_url'] : '',
            'context' => isset($source['context']) ? $source['context'] : '',
            'entity' => $meta['entity'],
            'entity_id' => $entity_id,
            'action' => $meta['action'],
            'webhook_id' => (int) $meta['id_webhook'],
            'attempt' => (int) $attempt,
            'timestamp' => time(),
            'date' => gmdate('c'),
        ];
    }

    /**
     * Send a JSON body to a webhook URL, log the result and schedule a retry if it failed
     *
     * @param string $url Target URL
     * @param string $body JSON body
     * @param string|null $headers Custom headers (one "Name: value" per line)
     * @param array $meta id_webhook, action, entity, test
     * @param int $attempt Attempt number (1 = first delivery)
     * @param int $id_origin ID of the log of the first attempt (0 if this is the first)
     * @param bool $auto_retry Schedule an automatic retry when it fails
     * @param int $id_log Existing (queued) log entry to complete instead of creating a new one
     * @return int HTTP code (0 if the connection failed)
     */
    public static function sendRequest($url, $body, $headers, array $meta, $attempt = 1, $id_origin = 0, $auto_retry = true, $id_log = 0)
    {
        // Default headers, which custom headers can override (matched by name, case-insensitive)
        $http_headers = ['content-type' => 'Content-Type: application/json', 'accept' => 'Accept: application/json'];
        $placeholders = self::getPlaceholderValues($meta, $body, $attempt);
        foreach (Webhook::getEffectiveHeaders($headers) as $header) {
            $header = Webhook::replacePlaceholders($header, $placeholders);
            $http_headers[strtolower(strstr($header, ':', true))] = $header;
        }

        // Keep (a truncated copy of) the response for the logs
        $response = '';
        $max_response = WebhookLog::getMaxResponse();
        $webhook = !empty($meta['id_webhook']) ? new Webhook((int) $meta['id_webhook']) : null;
        $has_webhook = $webhook && Validate::isLoadedObject($webhook);
        $timeout = $has_webhook && (int) $webhook->timeout > 0 ? (int) $webhook->timeout : WebhookLog::getTimeout();
        $max_retries = $has_webhook && $webhook->max_retries !== null && $webhook->max_retries !== '' ? (int) $webhook->max_retries : null;
        $started = microtime(true);

        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (&$response, $max_response) {
                if (strlen($response) < $max_response) {
                    $response .= substr($chunk, 0, $max_response - strlen($response));
                }

                return strlen($chunk);
            },
            CURLOPT_HTTPHEADER => array_values($http_headers),
            CURLOPT_FOLLOWLOCATION => WebhookLog::followRedirects(),
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_FORBID_REUSE => !empty($meta['test']) ? false : true,
            CURLOPT_CONNECTTIMEOUT => WebhookLog::getConnectTimeout(),
            CURLOPT_TIMEOUT => $timeout,
            // Security: SSL verification to prevent MITM attacks (configurable: auto / always / never)
            // VERIFYHOST only accepts 0 or 2 (true/1 is deprecated and raises a PHP Notice)
            CURLOPT_SSL_VERIFYHOST => WebhookLog::verifySsl() ? 2 : 0,
            CURLOPT_SSL_VERIFYPEER => WebhookLog::verifySsl(),
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
        ]);

        curl_exec($curl);

        $code = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error = curl_errno($curl) ? '[' . curl_errno($curl) . '] ' . curl_error($curl) : '';

        curl_close($curl);

        $next_retry = null;
        if ($auto_retry && empty($meta['test'])) {
            $next_retry = WebhookLog::getNextRetry($code, $attempt, $max_retries);
        }

        WebhookLog::record([
            'id_webhook' => $meta['id_webhook'],
            'action' => $meta['action'],
            'entity' => $meta['entity'],
            'url' => $url,
            'test' => !empty($meta['test']),
            'request_headers' => WebhookLog::maskHeaders(array_values($http_headers)),
            'request_body' => $body,
            'http_code' => $code,
            'response_body' => $response,
            'error' => $error,
            'duration' => (int) round((microtime(true) - $started) * 1000),
            'attempt' => $attempt,
            'id_origin' => $id_origin,
            'next_retry' => $next_retry,
            'id_log' => $id_log,
        ]);

        if (empty($meta['test']) && ($code < 200 || $code >= 300)) {
            WebhookLog::checkAlert((int) $meta['id_webhook']);
        }

        return $code;
    }

    public function isMcpCompliant(): bool
    {
        return true;
    }
}
