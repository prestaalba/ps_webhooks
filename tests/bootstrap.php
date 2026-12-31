<?php
/**
 * Minimal stand-ins for the PrestaShop classes used by the pure logic of the module,
 * so the unit tests run without a PrestaShop installation.
 */
define('_PS_VERSION_', '9.0.0');
define('_DB_PREFIX_', 'ps_');
define('_COOKIE_KEY_', 'test-cookie-key');

function pSQL($string, $html = false)
{
    return addslashes($string);
}

class ObjectModel
{
    const TYPE_INT = 1;
    const TYPE_BOOL = 2;
    const TYPE_STRING = 3;
    const TYPE_HTML = 4;
    const TYPE_DATE = 5;

    public $id;

    public function __construct($id = null)
    {
        if ($id && isset(Db::$rows[$id])) {
            $this->id = (int) $id;
            foreach (Db::$rows[$id] as $field => $value) {
                $this->$field = $value;
            }
        }
    }

    private function save()
    {
        foreach (array_keys(static::$definition['fields']) as $field) {
            Db::$rows[$this->id][$field] = $this->$field;
        }

        return true;
    }

    public function delete()
    {
        unset(Db::$rows[$this->id]);

        return true;
    }

    public function validateField($field, $value, $id_lang = null, $skip = [], $human_errors = false)
    {
        return true;
    }

    public function add($auto_date = true, $null_values = false)
    {
        $this->id = ++Db::$last_id;

        return $this->save();
    }

    public function update($null_values = false)
    {
        return $this->save();
    }
}

/** Webhook table kept in memory: understands only the queries of the module */
class Db
{
    public static $rows = [];
    public static $last_id = 0;

    public static function reset()
    {
        self::$rows = [];
        self::$last_id = 0;
    }

    public static function getInstance()
    {
        return new self();
    }

    public function execute($sql)
    {
        return true;
    }

    public function getValue($sql, $use_cache = true)
    {
        return 1;
    }

    public function executeS($sql, $array = true, $use_cache = true)
    {
        $found = [];
        foreach (self::$rows as $id => $row) {
            if ($sql instanceof DbQuery ? $sql->matches($row) : strpos($sql, 'iksir_connection = "' . $row['iksir_connection'] . '"') !== false) {
                $found[] = ['id_webhook' => $id];
            }
        }

        return $found;
    }
}

class DbQuery
{
    private $conditions = [];

    public function select($fields)
    {
    }

    public function from($table)
    {
    }

    public function where($condition)
    {
        $this->conditions[] = $condition;
    }

    public function matches(array $row)
    {
        foreach ($this->conditions as $condition) {
            if (preg_match('/^FIND_IN_SET\("([^"]*)", LOWER\(REPLACE\((\w+),/', $condition, $m)) {
                if (!in_array($m[1], explode(',', strtolower($row[$m[2]])), true)) {
                    return false;
                }
            } elseif ($condition === 'active = 1' && !$row['active']) {
                return false;
            }
        }

        return true;
    }
}

class WebserviceRequest
{
    public static function getResources()
    {
        return [
            'orders' => ['class' => 'Order'],
            'customers' => ['class' => 'Customer'],
            'addresses' => ['class' => 'Address'],
            'images' => ['description' => 'No class'],
        ];
    }
}

/** What the Iksir configuration uses of the module */
class FakeWebhooksModule
{
    public $version = '1.4.1';
    public $hooks = [];

    public function ensureSchema()
    {
        return true;
    }

    public function registerHook($hook)
    {
        if (!in_array($hook, $this->hooks, true)) {
            $this->hooks[] = $hook;
        }
    }

    public function unregisterHook($hook)
    {
        $this->hooks = array_values(array_diff($this->hooks, [$hook]));
    }
}

class Configuration
{
    public static $values = [];

    public static function get($key)
    {
        return array_key_exists($key, self::$values) ? self::$values[$key] : false;
    }

    public static function hasKey($key)
    {
        return array_key_exists($key, self::$values);
    }

    public static function updateValue($key, $value)
    {
        self::$values[$key] = $value;
    }
}

class Tools
{
    public static $secure = true;

    public static function usingSecureMode()
    {
        return self::$secure;
    }

    public static function substr($string, $start, $length = false)
    {
        return substr($string, $start, $length);
    }
}

class Validate
{
    public static function isLoadedObject($object)
    {
        return is_object($object) && !empty($object->id);
    }
}

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../classes/Webhook.php';
require_once __DIR__ . '/../classes/WebhookLog.php';
