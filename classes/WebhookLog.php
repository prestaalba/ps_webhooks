<?php
/**
 * PrestaShop Webhooks
 *
 * @author    Experto PrestaShop <https://www.youtube.com/@ExpertoPrestaShop>
 * @license   https://opensource.org/licenses/AFL-3.0  Academic Free License ("AFL") v. 3.0
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Log of the requests sent by the webhooks
 */
class WebhookLog extends ObjectModel
{
    const MAX_BODY = 65536;
    const MAX_RESPONSE = 16384;
    const DEFAULT_RETENTION_DAYS = 30;
    const DEFAULT_TIMEOUT = 30;
    const DEFAULT_MAX_RETRIES = 3;

    /** All the module settings (Configuration keys) */
    const SETTINGS = [
        'PS_WEBHOOKS_TIMEOUT', 'PS_WEBHOOKS_CONNECT_TIMEOUT', 'PS_WEBHOOKS_FOLLOW_REDIRECTS', 'PS_WEBHOOKS_SSL_VERIFY',
        'PS_WEBHOOKS_MAX_RETRIES', 'PS_WEBHOOKS_RETRY_DELAYS', 'PS_WEBHOOKS_RETRY_CODES', 'PS_WEBHOOKS_CRON_BATCH',
        'PS_WEBHOOKS_EXCLUDED_FIELDS', 'PS_WEBHOOKS_MASKED_HEADERS', 'PS_WEBHOOKS_HEADERS',
        'PS_WEBHOOKS_LOG_ENABLED', 'PS_WEBHOOKS_LOG_RETENTION', 'PS_WEBHOOKS_MAX_BODY', 'PS_WEBHOOKS_MAX_RESPONSE',
    ];


    public $id_webhook;
    public $action;
    public $entity;
    public $url;
    public $test = false;
    public $request_headers;
    public $request_body;
    public $http_code = 0;
    public $response_body;
    public $error;
    public $duration = 0;
    public $attempt = 1;
    public $id_origin = 0;
    public $next_retry;
    public $date_add;

    public static $definition = [
        'table' => 'webhook_log',
        'primary' => 'id_webhook_log',
        'fields' => [
            'id_webhook' => ['type' => self::TYPE_INT],
            'action' => ['type' => self::TYPE_STRING, 'size' => 10],
            'entity' => ['type' => self::TYPE_STRING, 'size' => 100],
            'url' => ['type' => self::TYPE_STRING, 'size' => 500],
            'test' => ['type' => self::TYPE_BOOL, 'validate' => 'isBool'],
            'request_headers' => ['type' => self::TYPE_HTML],
            'request_body' => ['type' => self::TYPE_HTML],
            'http_code' => ['type' => self::TYPE_INT],
            'response_body' => ['type' => self::TYPE_HTML],
            'error' => ['type' => self::TYPE_HTML],
            'duration' => ['type' => self::TYPE_INT],
            'attempt' => ['type' => self::TYPE_INT],
            'id_origin' => ['type' => self::TYPE_INT],
            'next_retry' => ['type' => self::TYPE_DATE, 'validate' => 'isDate', 'allow_null' => true],
            'date_add' => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],
        ],
    ];

    /**
     * Save the default value of every setting that has never been saved,
     * so the settings form shows the values really in use
     */
    public static function seedDefaults()
    {
        $defaults = [
            'PS_WEBHOOKS_TIMEOUT' => self::DEFAULT_TIMEOUT,
            'PS_WEBHOOKS_CONNECT_TIMEOUT' => 10,
            'PS_WEBHOOKS_FOLLOW_REDIRECTS' => 1,
            'PS_WEBHOOKS_SSL_VERIFY' => 0,
            'PS_WEBHOOKS_MAX_RETRIES' => self::DEFAULT_MAX_RETRIES,
            'PS_WEBHOOKS_RETRY_DELAYS' => '1,5,30,120,360',
            'PS_WEBHOOKS_RETRY_CODES' => '0,408,429,5xx',
            'PS_WEBHOOKS_CRON_BATCH' => 20,
            'PS_WEBHOOKS_EXCLUDED_FIELDS' => 'passwd,secure_key,password',
            'PS_WEBHOOKS_MASKED_HEADERS' => 'auth,token,key,secret,pass,cookie,signature',
            'PS_WEBHOOKS_LOG_ENABLED' => 1,
            'PS_WEBHOOKS_LOG_RETENTION' => self::DEFAULT_RETENTION_DAYS,
            'PS_WEBHOOKS_MAX_BODY' => self::MAX_BODY / 1024,
            'PS_WEBHOOKS_MAX_RESPONSE' => self::MAX_RESPONSE / 1024,
        ];
        foreach ($defaults as $key => $value) {
            if (!Configuration::hasKey($key)) {
                Configuration::updateValue($key, $value);
            }
        }
    }

    /**
     * Read a setting, falling back to its default when it was never saved
     *
     * @param string $key Configuration key
     * @param mixed $default Default value
     * @return mixed
     */
    public static function conf($key, $default)
    {
        $value = Configuration::get($key);

        return ($value === false || $value === null || $value === '') ? $default : $value;
    }

    /**
     * Split a comma/space/semicolon separated setting into a list
     *
     * @param string $key Configuration key
     * @param string $default Default value
     * @return array
     */
    public static function getList($key, $default)
    {
        return array_values(array_filter(preg_split('/[\s,;]+/', (string) self::conf($key, $default)), 'strlen'));
    }

    /**
     * Maximum stored request body size, in bytes
     */
    public static function getMaxBody()
    {
        return max(1, (int) self::conf('PS_WEBHOOKS_MAX_BODY', self::MAX_BODY / 1024)) * 1024;
    }

    /**
     * Maximum stored response size, in bytes
     */
    public static function getMaxResponse()
    {
        return max(1, (int) self::conf('PS_WEBHOOKS_MAX_RESPONSE', self::MAX_RESPONSE / 1024)) * 1024;
    }

    /**
     * Seconds allowed to connect to the webhook URL
     */
    public static function getConnectTimeout()
    {
        return max(1, (int) self::conf('PS_WEBHOOKS_CONNECT_TIMEOUT', 10));
    }

    /**
     * Entity fields that are never sent
     */
    public static function getExcludedFields()
    {
        return self::getList('PS_WEBHOOKS_EXCLUDED_FIELDS', 'passwd,secure_key,password');
    }

    /**
     * Number of due retries sent per cron run
     */
    public static function getCronBatch()
    {
        return max(1, (int) self::conf('PS_WEBHOOKS_CRON_BATCH', 20));
    }

    /**
     * Whether HTTP redirects are followed
     */
    public static function followRedirects()
    {
        return (bool) self::conf('PS_WEBHOOKS_FOLLOW_REDIRECTS', 1);
    }

    /**
     * Whether the SSL certificate of the target is verified: 0 = only when the shop uses HTTPS (auto), 1 = always, 2 = never
     */
    public static function verifySsl()
    {
        $mode = (int) self::conf('PS_WEBHOOKS_SSL_VERIFY', 0);

        return $mode === 1 || ($mode === 0 && Tools::usingSecureMode());
    }

    /**
     * Whether logging is enabled (default: yes)
     *
     * @return bool
     */
    public static function isEnabled()
    {
        $value = Configuration::get('PS_WEBHOOKS_LOG_ENABLED');

        return $value === false || $value === null || (bool) $value;
    }

    /**
     * Seconds to wait for the webhook response
     *
     * @return int
     */
    public static function getTimeout()
    {
        return max(1, (int) self::conf('PS_WEBHOOKS_TIMEOUT', self::DEFAULT_TIMEOUT));
    }

    /**
     * Maximum number of automatic retries (0 = disabled)
     *
     * @return int
     */
    public static function getMaxRetries()
    {
        return max(0, (int) self::conf('PS_WEBHOOKS_MAX_RETRIES', self::DEFAULT_MAX_RETRIES));
    }

    /**
     * Whether an HTTP status is worth retrying. The list is configurable:
     * exact codes and "Nxx" classes, e.g. "0,408,429,5xx" (0 = connection error / timeout)
     *
     * @param int $code
     * @return bool
     */
    public static function isRetryable($code)
    {
        $code = (int) $code;
        foreach (self::getList('PS_WEBHOOKS_RETRY_CODES', '0,408,429,5xx') as $rule) {
            $pattern = '/^' . str_ireplace('x', '\\d', preg_quote($rule, '/')) . '$/';
            if (preg_match($pattern, (string) $code)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Date of the next automatic retry after a failed attempt, or null when none is due
     *
     * @param int $code HTTP code of the attempt
     * @param int $attempt Attempt number just made
     * @param int|null $max_retries Per-webhook override of the maximum number of retries
     * @return string|null
     */
    public static function getNextRetry($code, $attempt, $max_retries = null)
    {
        $max = $max_retries === null ? self::getMaxRetries() : (int) $max_retries;
        if ($max < 1 || $attempt > $max || !self::isRetryable($code)) {
            return null;
        }
        // Delays in minutes, one per attempt (the last one is reused)
        $delays = array_map('floatval', self::getList('PS_WEBHOOKS_RETRY_DELAYS', '1,5,30,120,360'));
        $delays = $delays ?: [1];
        $minutes = $delays[min($attempt, count($delays)) - 1];

        return date('Y-m-d H:i:s', time() + (int) round($minutes * 60));
    }

    /**
     * Re-send the body of a logged request to its webhook.
     * Uses the webhook's current URL and headers (logged headers are masked).
     *
     * @param int $id_log Log ID
     * @param bool $manual True when triggered by a user (no further automatic retry is scheduled)
     * @return int|false HTTP code of the new attempt, false if it could not be re-sent
     */
    public static function resend($id_log, $manual = false)
    {
        $log = new WebhookLog((int) $id_log);
        if (!Validate::isLoadedObject($log)) {
            return false;
        }

        // This entry is being handled: no automatic retry anymore
        Db::getInstance()->execute('UPDATE `' . _DB_PREFIX_ . 'webhook_log` SET next_retry = NULL WHERE id_webhook_log = ' . (int) $log->id);

        $webhook = new Webhook((int) $log->id_webhook);
        if (!Validate::isLoadedObject($webhook) || (!$manual && !$webhook->active)) {
            return false;
        }
        // Automatic retries only concern failed deliveries
        if (!$manual && (!self::isRetryable($log->http_code) || $log->test)) {
            return false;
        }
        // A truncated body would be an invalid JSON
        if (!$log->request_body || strlen($log->request_body) >= self::getMaxBody()) {
            return false;
        }

        return Ps_Webhooks::sendRequest(
            $webhook->url,
            $log->request_body,
            $webhook->headers,
            ['id_webhook' => $webhook->id, 'action' => $log->action, 'entity' => $log->entity, 'test' => $manual && $log->test],
            (int) $log->attempt + 1,
            $log->id_origin ?: (int) $log->id,
            !$manual
        );
    }

    /**
     * Send the automatic retries that are due
     *
     * @param int $limit Maximum number of retries to send
     * @return int Number of retries sent
     */
    public static function processRetries($limit = null)
    {
        $limit = $limit ?: self::getCronBatch();
        $ids = Db::getInstance()->executeS(
            'SELECT id_webhook_log FROM `' . _DB_PREFIX_ . 'webhook_log`
             WHERE next_retry IS NOT NULL AND next_retry > "1000-01-01" AND next_retry <= "' . pSQL(date('Y-m-d H:i:s')) . '"
             ORDER BY next_retry ASC LIMIT ' . (int) $limit
        );

        $sent = 0;
        foreach ((array) $ids as $row) {
            // Claim the entry so two concurrent runs do not send it twice
            Db::getInstance()->execute('UPDATE `' . _DB_PREFIX_ . 'webhook_log` SET next_retry = NULL WHERE id_webhook_log = ' . (int) $row['id_webhook_log'] . ' AND next_retry IS NOT NULL');
            if (!Db::getInstance()->Affected_Rows()) {
                continue;
            }
            if (self::resend((int) $row['id_webhook_log']) !== false) {
                ++$sent;
            }
        }

        return $sent;
    }

    /**
     * Token protecting the cron URL
     *
     * @return string
     */
    public static function getCronToken()
    {
        return hash('sha256', _COOKIE_KEY_ . 'ps_webhooks_cron');
    }

    /**
     * Days to keep the logs (0 = keep forever)
     *
     * @return int
     */
    public static function getRetentionDays()
    {
        $value = Configuration::get('PS_WEBHOOKS_LOG_RETENTION');

        return ($value === false || $value === null || $value === '') ? self::DEFAULT_RETENTION_DAYS : max(0, (int) $value);
    }

    /**
     * Mask the value of sensitive headers (tokens, keys, passwords) before storing them
     *
     * @param array $headers List of "Name: value" strings
     * @return string
     */
    public static function maskHeaders(array $headers)
    {
        $lines = [];
        foreach ($headers as $header) {
            $name = strstr($header, ':', true);
            $keywords = array_map(function ($k) {
                return preg_quote($k, '/');
            }, self::getList('PS_WEBHOOKS_MASKED_HEADERS', 'auth,token,key,secret,pass,cookie,signature'));
            if ($keywords && preg_match('/' . implode('|', $keywords) . '/i', $name)) {
                $header = $name . ': ***';
            }
            $lines[] = $header;
        }

        return implode("\n", $lines);
    }

    /**
     * Store a log entry. Never throws: logging must not break the shop.
     *
     * @param array $data Column => value
     * @return bool
     */
    public static function record(array $data)
    {
        try {
            if (!self::isEnabled()) {
                return false;
            }

            $row = [
                'id_webhook' => (int) $data['id_webhook'],
                'action' => pSQL($data['action']),
                'entity' => pSQL($data['entity']),
                'url' => pSQL(Tools::substr($data['url'], 0, 500)),
                'test' => (int) !empty($data['test']),
                'request_headers' => pSQL($data['request_headers'], true),
                'request_body' => pSQL(Tools::substr((string) $data['request_body'], 0, self::getMaxBody()), true),
                'http_code' => (int) $data['http_code'],
                'response_body' => pSQL(Tools::substr((string) $data['response_body'], 0, self::getMaxResponse()), true),
                'error' => pSQL((string) $data['error'], true),
                'duration' => (int) $data['duration'],
                'attempt' => max(1, (int) $data['attempt']),
                'id_origin' => (int) $data['id_origin'],
                'next_retry' => empty($data['next_retry']) ? null : pSQL($data['next_retry']),
                'date_add' => date('Y-m-d H:i:s'),
            ];
            $result = Db::getInstance()->insert('webhook_log', $row, true);

            // Occasionally purge old entries
            if (mt_rand(1, 50) === 1) {
                self::purge();
            }

            return (bool) $result;
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Delete the logs older than the retention period
     */
    public static function purge()
    {
        $days = self::getRetentionDays();
        if ($days > 0) {
            Db::getInstance()->execute(
                'DELETE FROM `' . _DB_PREFIX_ . 'webhook_log` WHERE date_add < "' . pSQL(date('Y-m-d H:i:s', strtotime('-' . $days . ' days'))) . '"'
            );
        }
    }

    /**
     * Delete all the logs
     *
     * @return bool
     */
    public static function deleteAll()
    {
        return Db::getInstance()->execute('TRUNCATE TABLE `' . _DB_PREFIX_ . 'webhook_log`');
    }
}
