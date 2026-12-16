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

/**
 * Webhook class
 */
class Webhook extends ObjectModel
{
    /**
     * @var string Action type
     */
    public $action;

    /**
     * @var string Entity name
     */
    public $entity;

    /**
     * @var string Description of the webhook
     */
    public $description;

    /**
     * @var string URL to send the webhook
     */
    public $url;

    /**
     * @var string Custom HTTP headers, one "Name: value" per line
     */
    public $headers;

    /**
     * @var string|null Response timeout override in seconds (empty = global setting)
     */
    public $timeout;

    /**
     * @var string|null Automatic retries override (empty = global setting)
     */
    public $max_retries;

    /**
     * @var bool Active status of the webhook
     */
    public $active = true;

    /**
     * @var array Definition of the webhook object
     */
    public static $definition = [
        'table' => 'webhook',
        'primary' => 'id_webhook',
        'fields' => [
            'action' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'required' => true, 'size' => 10],
            'entity' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'required' => true, 'size' => 100],
            'active' => ['type' => self::TYPE_BOOL, 'validate' => 'isBool'],
            'description' => ['type' => self::TYPE_STRING],
            'headers' => ['type' => self::TYPE_HTML],
            'timeout' => ['type' => self::TYPE_STRING, 'size' => 5],
            'max_retries' => ['type' => self::TYPE_STRING, 'size' => 3],
            'url' => ['type' => self::TYPE_STRING, 'required' => true, 'size' => 200, 'validate' => 'isAbsoluteUrl'],
        ],
    ];

    /**
     * Headers that cannot be overridden because they would break the request
     */
    const FORBIDDEN_HEADERS = ['content-length', 'transfer-encoding', 'connection'];

    /**
     * Parse the raw headers text (one "Name: value" per line) into a list of valid header lines
     *
     * @param string|null $raw Raw headers text
     * @param array $errors Receives the invalid lines
     * @return array List of "Name: value" strings
     */
    public static function parseHeaders($raw, &$errors = [])
    {
        $headers = [];
        foreach (preg_split('/\r\n|\r|\n|<br\s*\/?>/i', (string) $raw) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (!preg_match('/^([A-Za-z0-9!#$%&\'*+.^_`|~-]+)\s*:\s*([^\x00-\x08\x0A-\x1F\x7F]*)$/', $line, $m)
                || in_array(strtolower($m[1]), self::FORBIDDEN_HEADERS, true)) {
                $errors[] = $line;
                continue;
            }
            $headers[] = $m[1] . ': ' . trim($m[2]);
        }

        return $headers;
    }

    /**
     * Headers actually sent for a webhook: the global headers (settings) overridden by the
     * webhook's own headers. A header with an empty value ("X-Api-Key:") removes the global one.
     *
     * @param string|null $webhook_headers Raw headers of the webhook
     * @return array Header lines, "Name: value"
     */
    public static function getEffectiveHeaders($webhook_headers)
    {
        $merged = [];
        $lines = array_merge(
            self::parseHeaders(Configuration::get('PS_WEBHOOKS_HEADERS')),
            self::parseHeaders($webhook_headers)
        );
        foreach ($lines as $line) {
            $name = strtolower(strstr($line, ':', true));
            $value = trim(substr(strstr($line, ':'), 1));
            if ($value === '') {
                unset($merged[$name]);
            } else {
                $merged[$name] = $line;
            }
        }

        return array_values($merged);
    }

    /**
     * {@inheritdoc}
     */
    public function validateField($field, $value, $id_lang = null, $skip = [], $human_errors = false)
    {
        if ($field === 'headers') {
            $invalid = [];
            self::parseHeaders($value, $invalid);
            if ($invalid) {
                return 'Invalid HTTP header(s): ' . implode(', ', array_map('strip_tags', $invalid));
            }

            return true;
        }

        if (in_array($field, ['timeout', 'max_retries'], true)) {
            return ($value === '' || $value === null || ctype_digit((string) $value)) ? true : 'Invalid value for ' . $field . ' (positive integer or empty)';
        }

        return parent::validateField($field, $value, $id_lang, $skip, $human_errors);
    }

    /**
     * Retrieve webhook IDs based on action and entity
     * 
     * @param string $hook The hook name to search for
     * @return array The webhook IDs matching the criteria
     */
    public static function getIdsByActionEntity($hook)
    {
        $query = new DbQuery();
        $query->select('id_webhook');
        $query->from('webhook');
        $query->where('CONCAT(entity, action) = "' . pSQL(strtolower($hook)) . '"');
        $query->where('active = 1');

        $data = Db::getInstance()->executeS($query);

        return array_column($data, 'id_webhook');
    }

    /**
     * Get the hook name for this webhook
     *
     * @return string Hook name
     */
    public function getHookName()
    {
        return 'actionObject' . ucfirst($this->entity) . ucfirst($this->action) . 'After';
    }

    /**
     * Delete all webhooks
     *
     * @return bool True if installation succeeded, false otherwise
     */
    public static function deleteAll()
    {
        return Db::getInstance()->execute('TRUNCATE TABLE ' . _DB_PREFIX_ . 'webhook');
    }
}
