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

    public function validateField($field, $value, $id_lang = null, $skip = [], $human_errors = false)
    {
        return true;
    }

    public function add($auto_date = true, $null_values = false)
    {
        return true;
    }

    public function update($null_values = false)
    {
        return true;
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

require_once __DIR__ . '/../classes/Webhook.php';
require_once __DIR__ . '/../classes/WebhookLog.php';
