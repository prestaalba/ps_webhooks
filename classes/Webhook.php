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
     * @var string|null Iksir connection that manages this webhook (null = created by hand)
     */
    public $iksir_connection;

    /**
     * @var array Definition of the webhook object
     */
    public static $definition = [
        'table' => 'webhook',
        'primary' => 'id_webhook',
        'fields' => [
            'action' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'required' => true, 'size' => 30],
            'entity' => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'required' => true, 'size' => 10000],
            'active' => ['type' => self::TYPE_BOOL, 'validate' => 'isBool'],
            'description' => ['type' => self::TYPE_STRING],
            'headers' => ['type' => self::TYPE_HTML],
            'timeout' => ['type' => self::TYPE_STRING, 'size' => 5],
            'max_retries' => ['type' => self::TYPE_STRING, 'size' => 3],
            'iksir_connection' => ['type' => self::TYPE_STRING, 'size' => 64],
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
     * Query parameters that must never leave the shop (CSRF tokens, keys, passwords)
     */
    const SENSITIVE_QUERY = '/token|key|secret|pass|auth|signature|cookie/i';

    /**
     * Clean a request URL before sending it to a third party: sensitive query parameters
     * are removed and the (secret) back office folder name is replaced by "admin".
     *
     * @param string $url Full URL
     * @param string|null $admin_dir Name of the back office folder
     * @return string
     */
    public static function sanitizeRequestUrl($url, $admin_dir = null)
    {
        $parts = parse_url((string) $url);
        if (!$parts || empty($parts['host'])) {
            return '';
        }

        $query = '';
        if (!empty($parts['query'])) {
            parse_str($parts['query'], $params);
            foreach (array_keys($params) as $name) {
                if (preg_match(self::SENSITIVE_QUERY, $name)) {
                    unset($params[$name]);
                }
            }
            $query = $params ? '?' . http_build_query($params) : '';
        }

        $path = isset($parts['path']) ? $parts['path'] : '/';
        if ($admin_dir) {
            $path = preg_replace('#/' . preg_quote(basename(rtrim($admin_dir, '/')), '#') . '(?=/|$)#', '/admin', $path);
        }

        return (isset($parts['scheme']) ? $parts['scheme'] . '://' : '//')
            . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '') . $path . $query;
    }

    /**
     * Replace {{placeholders}} in a text. Unknown placeholders are left untouched.
     *
     * @param string $text
     * @param array $vars Name => value
     * @return string
     */
    public static function replacePlaceholders($text, array $vars)
    {
        return preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/i', function ($m) use ($vars) {
            $key = strtolower($m[1]);

            return array_key_exists($key, $vars) ? (string) $vars[$key] : $m[0];
        }, (string) $text);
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

        if ($field === 'action') {
            $actions = array_filter(explode(',', self::normalizeList($value, true)), 'strlen');

            return ($actions && !array_diff($actions, self::ACTIONS)) ? true : 'Invalid action(s): use add, update and/or delete';
        }

        if (in_array($field, ['timeout', 'max_retries'], true)) {
            return ($value === '' || $value === null || ctype_digit((string) $value)) ? true : 'Invalid value for ' . $field . ' (positive integer or empty)';
        }

        return parent::validateField($field, $value, $id_lang, $skip, $human_errors);
    }

    const ACTIONS = ['add', 'update', 'delete'];

    /**
     * Normalize a comma separated list (array accepted): trim, remove empty values and duplicates
     *
     * @param string|array $list
     * @param bool $lower Lowercase the values
     * @return string
     */
    public static function normalizeList($list, $lower = false)
    {
        $items = is_array($list) ? $list : preg_split('/[\s,;]+/', (string) $list);
        $items = array_filter(array_map('trim', $items), 'strlen');
        if ($lower) {
            $items = array_map('strtolower', $items);
        }

        return implode(',', array_unique($items));
    }

    /**
     * @return array Actions of this webhook (add, update, delete)
     */
    public function getActions()
    {
        return array_values(array_filter(explode(',', self::normalizeList($this->action, true))));
    }

    /**
     * @return array Entities (class names) of this webhook
     */
    public function getEntities()
    {
        return array_values(array_filter(explode(',', self::normalizeList($this->entity))));
    }

    /**
     * Split a hook name without prefix/suffix (e.g. "ProductAdd") into entity and action
     *
     * @param string $hook Hook name, e.g. "ProductAdd" or "actionObjectProductAddAfter"
     * @return array [entity (lowercase), action] or [null, null]
     */
    public static function parseHook($hook)
    {
        $hook = strtolower(preg_replace('/^actionobject|after$/i', '', $hook));
        foreach (self::ACTIONS as $action) {
            if (substr($hook, -strlen($action)) === $action && strlen($hook) > strlen($action)) {
                return [substr($hook, 0, -strlen($action)), $action];
            }
        }

        return [null, null];
    }

    /**
     * Retrieve webhook IDs based on action and entity
     *
     * @param string $hook The hook name to search for (e.g. "ProductAdd")
     * @param bool $only_active Only the enabled webhooks
     * @return array The webhook IDs matching the criteria
     */
    public static function getIdsByActionEntity($hook, $only_active = true)
    {
        list($entity, $action) = self::parseHook($hook);
        if ($entity === null) {
            return [];
        }

        $query = new DbQuery();
        $query->select('id_webhook');
        $query->from('webhook');
        $query->where('FIND_IN_SET("' . pSQL($entity) . '", LOWER(REPLACE(entity, " ", "")))');
        $query->where('FIND_IN_SET("' . pSQL($action) . '", LOWER(REPLACE(action, " ", "")))');
        if ($only_active) {
            $query->where('active = 1');
        }

        $data = Db::getInstance()->executeS($query);

        return array_column($data ?: [], 'id_webhook');
    }

    /**
     * Names of the PrestaShop hooks this webhook listens to (one per action and entity)
     *
     * @return array
     */
    public function getHookNames()
    {
        $names = [];
        foreach ($this->getEntities() as $entity) {
            foreach ($this->getActions() as $action) {
                $names[] = 'actionObject' . ucfirst($entity) . ucfirst($action) . 'After';
            }
        }

        return $names;
    }

    /**
     * Register the PrestaShop hooks used by this webhook
     *
     * @param Module $module
     */
    public function registerHooks($module)
    {
        foreach ($this->getHookNames() as $hook) {
            $module->registerHook($hook);
        }
    }

    /**
     * Unregister the hooks used by this webhook, unless another webhook still needs them
     *
     * @param Module $module
     */
    public function unregisterHooks($module)
    {
        foreach ($this->getHookNames() as $hook) {
            $others = array_diff(self::getIdsByActionEntity(substr($hook, 12, -5), false), [(int) $this->id]);
            if (!$others) {
                $module->unregisterHook($hook);
            }
        }
    }

    /**
     * {@inheritdoc}
     */
    public function add($auto_date = true, $null_values = false)
    {
        $this->action = self::normalizeList($this->action, true);
        $this->entity = self::normalizeList($this->entity);

        return parent::add($auto_date, $null_values);
    }

    /**
     * {@inheritdoc}
     */
    public function update($null_values = false)
    {
        $this->action = self::normalizeList($this->action, true);
        $this->entity = self::normalizeList($this->entity);

        return parent::update($null_values);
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
