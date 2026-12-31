<?php
/**
 * PrestaShop Webhooks - Iksir configuration API
 *
 * @author    Experto PrestaShop <https://www.youtube.com/@ExpertoPrestaShop>
 * @license   https://opensource.org/licenses/AFL-3.0  Academic Free License ("AFL") v. 3.0
 */

namespace ExpertoPrestaShop\Webhooks\Iksir;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Reads and replaces the webhooks managed by an Iksir connection.
 * Webhooks created by hand (no iksir_connection) are never read nor changed.
 */
class IksirConfigurationStore
{
    /** Header in which the shop sends the Iksir API key */
    const API_KEY_HEADER = 'X-Api-Key';

    const DESCRIPTION = 'Iksir';
    const MASK = '***';
    const MAX_URL = 200;
    const LOCK_TIMEOUT = 10;

    /** @var \Module */
    private $module;

    public function __construct($module)
    {
        $this->module = $module;
    }

    /**
     * Current configuration. Header values are masked: the API key never leaves the shop.
     *
     * @param string $connectionId
     * @return array
     */
    public function read($connectionId)
    {
        $this->module->ensureSchema();

        $webhooks = [];
        $apiKeyDefined = false;
        foreach ($this->load($connectionId) as $webhook) {
            $headers = [];
            foreach (\Webhook::parseHeaders($webhook->headers) as $line) {
                $name = strstr($line, ':', true);
                $headers[$name] = self::MASK;
                $apiKeyDefined = $apiKeyDefined || strcasecmp($name, self::API_KEY_HEADER) === 0;
            }
            $webhooks[] = [
                'url' => $webhook->url,
                'entities' => $webhook->getEntities(),
                'actions' => $webhook->getActions(),
                'active' => (bool) $webhook->active,
                'headers' => $headers,
            ];
        }

        return [
            'connectionId' => (string) $connectionId,
            'apiKeyDefined' => $apiKeyDefined,
            'moduleVersion' => $this->module->version,
            'webhooks' => $webhooks,
        ];
    }

    /**
     * Replace the webhooks of the connection by the given list. Sending the same list again
     * changes nothing; an unchanged webhook keeps its ID, so its logs and retries still work.
     *
     * @param string $connectionId
     * @param string|null $apiKey
     * @param array|null $webhooks
     * @throws InvalidIksirConfigurationException Nothing is changed in that case
     */
    public function replace($connectionId, $apiKey, $webhooks)
    {
        $wanted = $this->normalize($apiKey, $webhooks);
        $this->module->ensureSchema();

        $db = \Db::getInstance();
        $lock = 'ps_webhooks_' . md5(_DB_PREFIX_ . $connectionId);
        // Two identical requests at the same time must not create the webhooks twice
        if (!(int) $db->getValue('SELECT GET_LOCK("' . $lock . '", ' . self::LOCK_TIMEOUT . ')', false)) {
            throw new \RuntimeException('Another configuration of this connection is in progress.');
        }

        try {
            $this->apply($connectionId, $wanted);
        } finally {
            $db->getValue('SELECT RELEASE_LOCK("' . $lock . '")', false);
        }
    }

    private function apply($connectionId, array $wanted)
    {
        $db = \Db::getInstance();
        $kept = [];
        $obsolete = [];

        $db->execute('START TRANSACTION');
        try {
            foreach ($this->load($connectionId) as $webhook) {
                $key = self::key($webhook->url, $webhook->getEntities(), $webhook->getActions());
                if (isset($wanted[$key])) {
                    $this->write($webhook, $connectionId, $wanted[$key]);
                    unset($wanted[$key]);
                    $kept[] = $webhook;
                } else {
                    $obsolete[] = $webhook;
                }
            }
            foreach ($wanted as $values) {
                $webhook = new \Webhook();
                $this->write($webhook, $connectionId, $values);
                $kept[] = $webhook;
            }
            foreach ($obsolete as $webhook) {
                if (!$webhook->delete()) {
                    throw new \RuntimeException('A webhook could not be deleted.');
                }
            }
            $db->execute('COMMIT');
        } catch (\Throwable $e) {
            $db->execute('ROLLBACK');
            throw $e;
        }

        // Once the rows are saved: a hook still used by another webhook stays registered
        foreach ($obsolete as $webhook) {
            $webhook->unregisterHooks($this->module);
        }
        foreach ($kept as $webhook) {
            $webhook->registerHooks($this->module);
        }
    }

    private function write($webhook, $connectionId, array $values)
    {
        $exists = (bool) $webhook->id;
        if ($exists && $webhook->headers === $values['headers'] && (bool) $webhook->active === $values['active']) {
            return;
        }

        $webhook->iksir_connection = (string) $connectionId;
        $webhook->url = $values['url'];
        $webhook->entity = implode(',', $values['entities']);
        $webhook->action = implode(',', $values['actions']);
        $webhook->headers = $values['headers'];
        $webhook->active = $values['active'];
        if (!$exists) {
            $webhook->description = self::DESCRIPTION;
        }
        if (!($exists ? $webhook->update() : $webhook->add())) {
            throw new \RuntimeException('A webhook could not be saved.');
        }
    }

    /**
     * @return \Webhook[]
     */
    private function load($connectionId)
    {
        $rows = \Db::getInstance()->executeS(
            'SELECT id_webhook FROM `' . _DB_PREFIX_ . 'webhook`'
            . ' WHERE iksir_connection = "' . pSQL($connectionId) . '" ORDER BY id_webhook',
            true,
            false
        );

        return array_map(function ($row) {
            return new \Webhook((int) $row['id_webhook']);
        }, $rows ?: []);
    }

    /**
     * Validate the whole list before anything is written
     *
     * @return array Webhooks indexed by what identifies them (URL, entities, actions)
     */
    private function normalize($apiKey, $webhooks)
    {
        $apiKey = trim((string) $apiKey);
        // No space or control character (header injection), no {{placeholder}} (replaced when sending)
        if (!preg_match('/^[\x21-\x7E]+$/D', $apiKey) || strpos($apiKey, '{{') !== false) {
            throw new InvalidIksirConfigurationException('apiKey: a non-empty key without spaces is required.');
        }
        if (!is_array($webhooks)) {
            throw new InvalidIksirConfigurationException('webhooks: the complete list is required (empty to remove them all).');
        }

        $available = $webhooks ? $this->getAvailableEntities() : [];
        $wanted = [];
        foreach (array_values($webhooks) as $i => $webhook) {
            $at = 'webhooks[' . $i . ']';
            if (!is_array($webhook)) {
                throw new InvalidIksirConfigurationException($at . ': an object is required.');
            }
            $webhook += ['url' => null, 'entities' => null, 'actions' => null, 'active' => true, 'headers' => []];
            if (!is_bool($webhook['active'])) {
                throw new InvalidIksirConfigurationException($at . '.active: true or false is required.');
            }
            $values = [
                'url' => $this->normalizeUrl($at . '.url', $webhook['url']),
                'entities' => $this->normalizeChoices($at . '.entities', $webhook['entities'], $available),
                'actions' => $this->normalizeChoices($at . '.actions', $webhook['actions'], \Webhook::ACTIONS),
                'active' => $webhook['active'],
                'headers' => $this->normalizeHeaders($at . '.headers', $webhook['headers'], $apiKey),
            ];
            $key = self::key($values['url'], $values['entities'], $values['actions']);
            if (isset($wanted[$key])) {
                throw new InvalidIksirConfigurationException($at . ': same URL, entities and actions as another webhook of the list.');
            }
            $wanted[$key] = $values;
        }

        return $wanted;
    }

    private function normalizeUrl($at, $url)
    {
        $url = is_string($url) ? trim($url) : '';
        if (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $url) || strlen($url) > self::MAX_URL) {
            throw new InvalidIksirConfigurationException($at . ': an http(s) URL of ' . self::MAX_URL . ' characters at most is required.');
        }

        return $url;
    }

    private function normalizeChoices($at, $values, array $choices)
    {
        if (!is_array($values) || !$values) {
            throw new InvalidIksirConfigurationException($at . ': a non-empty list is required.');
        }
        $names = [];
        foreach ($choices as $choice) {
            $names[strtolower($choice)] = $choice;
        }
        $result = [];
        foreach ($values as $value) {
            $name = is_string($value) ? strtolower(trim($value)) : '';
            if (!isset($names[$name])) {
                throw new InvalidIksirConfigurationException($at . ': unknown value ' . json_encode($value) . '.');
            }
            $result[] = $names[$name];
        }

        return array_values(array_unique($result));
    }

    /**
     * @return string Header lines as stored by the module, the API key first
     */
    private function normalizeHeaders($at, $headers, $apiKey)
    {
        if (!is_array($headers)) {
            throw new InvalidIksirConfigurationException($at . ': an object {name: value} is required.');
        }
        $lines = [self::API_KEY_HEADER . ': ' . $apiKey];
        foreach ($headers as $name => $value) {
            if (strcasecmp((string) $name, self::API_KEY_HEADER) === 0) {
                throw new InvalidIksirConfigurationException($at . ': ' . self::API_KEY_HEADER . ' is set from apiKey.');
            }
            $invalid = [];
            $parsed = is_string($value) ? \Webhook::parseHeaders($name . ': ' . $value, $invalid) : [];
            // Exactly one line: a line break in the value would add another header
            if ($invalid || count($parsed) !== 1) {
                throw new InvalidIksirConfigurationException($at . ': invalid header ' . json_encode((string) $name) . '.');
            }
            $lines[] = $parsed[0];
        }

        return implode("\n", $lines);
    }

    /**
     * Entities offered by the form of the back office
     *
     * @return string[]
     */
    private function getAvailableEntities()
    {
        return array_values(array_unique(array_filter(array_column(\WebserviceRequest::getResources(), 'class'))));
    }

    private static function key($url, array $entities, array $actions)
    {
        $entities = array_map('strtolower', $entities);
        sort($entities);
        sort($actions);

        return $url . '|' . implode(',', $entities) . '|' . implode(',', $actions);
    }
}
