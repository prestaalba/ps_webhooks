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
 * Admin controller for webhooks management
 */
class AdminWebhooksController extends ModuleAdminController
{
    /**
     * Constructor for the AdminWebhooksController
     */
    public function __construct()
    {
        $this->table = 'webhook';
        $this->className = 'Webhook';
        $this->context = Context::getContext();
        $this->lang = false;
        $this->allow_export = false;
        $this->bootstrap = true;

        parent::__construct();

        $this->bulk_actions = [
            'delete' => ['text' => $this->module->l('Delete selected', 'AdminWebhooks'), 'confirm' => $this->module->l('Delete selected items?', 'AdminWebhooks')],
            'enableSelection' => ['text' => $this->module->l('Enable selection', 'AdminWebhooks')],
            'disableSelection' => ['text' => $this->module->l('Disable selection', 'AdminWebhooks')],
        ];

        $resources = WebserviceRequest::getResources();
        $resources = array_filter($resources, function ($resource) {
            return !empty($resource['class']);
        });
        $list = array_column($resources, 'class');
        $entities = array_combine($list, $list);
        $actions = [
            'add' => $this->module->l('Created', 'AdminWebhooks'),
            'update' => $this->module->l('Updated', 'AdminWebhooks'),
            'delete' => $this->module->l('Deleted', 'AdminWebhooks'),
        ];

        $this->fields_list = [
            'action' => [
                'title' => $this->module->l('Action', 'AdminWebhooks'),
                'filter_key' => 'a!action',
                'callback' => 'renderActions',
            ],
            'entity' => [
                'title' => $this->module->l('Entity', 'AdminWebhooks'),
                'filter_key' => 'a!entity',
                'callback' => 'renderEntities',
            ],
            'url' => [
                'title' => $this->module->l('URL', 'AdminWebhooks'),
                'align' => 'left',
                'orderby' => false,
            ],
            'description' => [
                'title' => $this->module->l('Description', 'AdminWebhooks'),
                'align' => 'left',
                'orderby' => false,
            ],
            'active' => [
                'title' => $this->module->l('Enabled', 'AdminWebhooks'),
                'align' => 'center',
                'active' => 'status',
                'type' => 'bool',
                'orderby' => false,
                'width' => 32,
            ],
        ];

        $this->fields_form = [
            'legend' => [
                'title' => $this->module->l('Webhook', 'AdminWebhooks'),
            ],
            'input' => [
                [
                    'type' => 'select',
                    'label' => $this->module->l('Action', 'AdminWebhooks'),
                    'name' => 'webhook_actions[]',
                    'id' => 'webhook_actions',
                    'required' => true,
                    'multiple' => true,
                    'class' => 'pswh-multiselect',
                    'desc' => $this->module->l('Select one or several actions.', 'AdminWebhooks'),
                    'options' => [
                        'query' => [
                            ['id' => 'add', 'name' => $this->module->l('Created', 'AdminWebhooks')],
                            ['id' => 'update', 'name' => $this->module->l('Updated', 'AdminWebhooks')],
                            ['id' => 'delete', 'name' => $this->module->l('Deleted', 'AdminWebhooks')],
                        ],
                        'id' => 'id',
                        'name' => 'name',
                    ],
                ],
                [
                    'type' => 'select',
                    'label' => $this->module->l('Entity', 'AdminWebhooks'),
                    'name' => 'webhook_entities[]',
                    'id' => 'webhook_entities',
                    'required' => true,
                    'multiple' => true,
                    'class' => 'pswh-multiselect',
                    'desc' => $this->module->l('Select one or several entities.', 'AdminWebhooks'),
                    'options' => [
                        'query' => $resources,
                        'id' => 'class',
                        'name' => 'class',
                    ],
                ],
                [
                    'type' => 'text',
                    'label' => $this->module->l('URL', 'AdminWebhooks'),
                    'name' => 'url',
                    'size' => 100,
                    'required' => true,
                    'desc' => $this->module->l('Remote URL.', 'AdminWebhooks'),
                ],
                [
                    'type' => 'textarea',
                    'label' => $this->module->l('Headers', 'AdminWebhooks'),
                    'name' => 'headers',
                    'rows' => 4,
                    'cols' => 110,
                    'desc' => $this->module->l('Optional HTTP headers for this webhook, one per line, in the format "Name: value" (e.g. Authorization: Bearer YOUR_TOKEN, Host: api.example.com). They are added to the default headers (Settings below) and override those with the same name; use an empty value (e.g. "X-Api-Key:") to remove a default header. Values can contain placeholders: {{shop_url}}, {{shop_domain}}, {{shop_name}}, {{entity}}, {{entity_id}}, {{action}}, {{webhook_id}}, {{attempt}}, {{timestamp}}, {{date}}.', 'AdminWebhooks'),
                ],
                [
                    'type' => 'text',
                    'label' => $this->module->l('Response timeout', 'AdminWebhooks'),
                    'name' => 'timeout',
                    'class' => 'fixed-width-sm',
                    'suffix' => $this->module->l('seconds', 'AdminWebhooks'),
                    'desc' => $this->module->l('Leave empty to use the global setting (Settings below).', 'AdminWebhooks'),
                ],
                [
                    'type' => 'text',
                    'label' => $this->module->l('Automatic retries', 'AdminWebhooks'),
                    'name' => 'max_retries',
                    'class' => 'fixed-width-sm',
                    'desc' => $this->module->l('Maximum retries when a delivery fails. 0 = none. Leave empty to use the global setting.', 'AdminWebhooks'),
                ],
                [
                    'type' => 'textarea',
                    'label' => $this->module->l('Description', 'AdminWebhooks'),
                    'name' => 'description',
                    'rows' => 3,
                    'cols' => 110,
                ],
                [
                    'type' => 'switch',
                    'label' => $this->module->l('Status', 'AdminWebhooks'),
                    'name' => 'active',
                    'required' => false,
                    'class' => 't',
                    'is_bool' => true,
                    'values' => [
                        [
                            'id' => 'active_on',
                            'value' => 1,
                            'label' => $this->module->l('Enabled', 'AdminWebhooks'),
                        ],
                        [
                            'id' => 'active_off',
                            'value' => 0,
                            'label' => $this->module->l('Disabled', 'AdminWebhooks'),
                        ],
                    ],
                ],
            ],
            'submit' => [
                'title' => $this->module->l('Save', 'AdminWebhooks'),
            ],
        ];

        $this->fields_options = [
            'delivery' => [
                'title' => $this->module->l('Delivery', 'AdminWebhooks'),
                'icon' => 'icon-cogs',
                'fields' => [
                    'PS_WEBHOOKS_HEADERS' => [
                        'title' => $this->module->l('Default headers', 'AdminWebhooks'),
                        'type' => 'textarea',
                        'cols' => 70,
                        'rows' => 4,
                        'desc' => $this->module->l('Headers sent with every webhook, one "Name: value" per line (e.g. X-Api-Key: abc123). Each webhook can override them with its own headers; a header with an empty value (e.g. "X-Api-Key:") removes the default one for that webhook. Placeholders: {{shop_url}}, {{shop_domain}}, {{shop_name}}, {{entity}}, {{entity_id}}, {{action}}, {{webhook_id}}, {{attempt}}, {{timestamp}}, {{date}}.', 'AdminWebhooks'),
                    ],
                    'PS_WEBHOOKS_DELIVERY' => [
                        'title' => $this->module->l('Delivery mode', 'AdminWebhooks'),
                        'type' => 'select',
                        'cast' => 'intval',
                        'identifier' => 'id',
                        'list' => [
                            ['id' => 1, 'name' => $this->module->l('After the response (does not slow the shop)', 'AdminWebhooks')],
                            ['id' => 2, 'name' => $this->module->l('Queue, sent by cron (requires the cron job)', 'AdminWebhooks')],
                            ['id' => 0, 'name' => $this->module->l('Immediately (the shop waits for the response)', 'AdminWebhooks')],
                        ],
                        'desc' => $this->module->l('"After the response" sends the webhook once the page has been delivered to the visitor (best with PHP-FPM). "Queue" stores the request and sends it from the cron URL; it needs logs enabled. Test and Resend are always immediate.', 'AdminWebhooks'),
                    ],
                    'PS_WEBHOOKS_TIMEOUT' => [
                        'title' => $this->module->l('Response timeout', 'AdminWebhooks'),
                        'type' => 'text',
                        'validation' => 'isUnsignedInt',
                        'cast' => 'intval',
                        'class' => 'fixed-width-sm',
                        'suffix' => $this->module->l('seconds', 'AdminWebhooks'),
                        'desc' => $this->module->l('Seconds to wait for the response. The shop waits this long on each send, so keep it as low as your endpoint allows. Can be overridden per webhook.', 'AdminWebhooks'),
                    ],
                    'PS_WEBHOOKS_CONNECT_TIMEOUT' => [
                        'title' => $this->module->l('Connection timeout', 'AdminWebhooks'),
                        'type' => 'text',
                        'validation' => 'isUnsignedInt',
                        'cast' => 'intval',
                        'class' => 'fixed-width-sm',
                        'suffix' => $this->module->l('seconds', 'AdminWebhooks'),
                        'desc' => $this->module->l('Seconds allowed to connect to the target.', 'AdminWebhooks'),
                    ],
                    'PS_WEBHOOKS_FOLLOW_REDIRECTS' => [
                        'title' => $this->module->l('Follow redirects', 'AdminWebhooks'),
                        'type' => 'bool',
                        'validation' => 'isBool',
                        'cast' => 'intval',
                        'desc' => $this->module->l('If enabled, the body and headers (including tokens) are also sent to the redirect target.', 'AdminWebhooks'),
                    ],
                    'PS_WEBHOOKS_SSL_VERIFY' => [
                        'title' => $this->module->l('Verify SSL certificate', 'AdminWebhooks'),
                        'type' => 'select',
                        'cast' => 'intval',
                        'identifier' => 'id',
                        'list' => [['id' => 0, 'name' => $this->module->l('Auto', 'AdminWebhooks')], ['id' => 1, 'name' => $this->module->l('Always', 'AdminWebhooks')], ['id' => 2, 'name' => $this->module->l('Never', 'AdminWebhooks')]],
                        'desc' => $this->module->l('Auto verifies the certificate only when the shop itself uses HTTPS.', 'AdminWebhooks'),
                    ],
                    'PS_WEBHOOKS_EXCLUDED_FIELDS' => [
                        'title' => $this->module->l('Fields never sent', 'AdminWebhooks'),
                        'type' => 'text',
                        'class' => 'fixed-width-xxl',
                        'desc' => $this->module->l('Comma separated entity fields removed from the payload (e.g. passwd, secure_key, password).', 'AdminWebhooks'),
                    ],
                ],
                'submit' => ['title' => $this->module->l('Save', 'AdminWebhooks')],
            ],
            'retries' => [
                'title' => $this->module->l('Retries', 'AdminWebhooks'),
                'icon' => 'icon-refresh',
                'fields' => [
                    'PS_WEBHOOKS_MAX_RETRIES' => [
                        'title' => $this->module->l('Automatic retries', 'AdminWebhooks'),
                        'type' => 'text',
                        'validation' => 'isUnsignedInt',
                        'cast' => 'intval',
                        'class' => 'fixed-width-sm',
                        'suffix' => $this->module->l('times', 'AdminWebhooks'),
                        'desc' => $this->module->l('Retries are sent by calling this URL from a cron job, e.g. every minute:', 'AdminWebhooks') . '<br><code>' . Tools::safeOutput($this->context->link->getModuleLink($this->module->name, 'cron', ['token' => WebhookLog::getCronToken()])) . '</code>' . '<br>' . $this->module->l('0 = disabled. Can be overridden per webhook.', 'AdminWebhooks'),
                    ],
                    'PS_WEBHOOKS_RETRY_DELAYS' => [
                        'title' => $this->module->l('Delays between retries', 'AdminWebhooks'),
                        'type' => 'text',
                        'class' => 'fixed-width-xxl',
                        'desc' => $this->module->l('Minutes to wait before each retry, comma separated (the last value is reused). Example: 1,5,30,120,360', 'AdminWebhooks'),
                    ],
                    'PS_WEBHOOKS_RETRY_CODES' => [
                        'title' => $this->module->l('Retry on', 'AdminWebhooks'),
                        'type' => 'text',
                        'class' => 'fixed-width-xxl',
                        'desc' => $this->module->l('HTTP codes that trigger a retry, comma separated. Use Nxx for a class and 0 for connection errors and timeouts. Example: 0,408,429,5xx', 'AdminWebhooks'),
                    ],
                    'PS_WEBHOOKS_CRON_BATCH' => [
                        'title' => $this->module->l('Retries per cron run', 'AdminWebhooks'),
                        'type' => 'text',
                        'validation' => 'isUnsignedInt',
                        'cast' => 'intval',
                        'class' => 'fixed-width-sm',
                        'desc' => $this->module->l('Maximum number of retries sent each time the cron URL is called.', 'AdminWebhooks'),
                    ],
                ],
                'submit' => ['title' => $this->module->l('Save', 'AdminWebhooks')],
            ],
            'alerts' => [
                'title' => $this->module->l('Alerts', 'AdminWebhooks'),
                'icon' => 'icon-envelope',
                'fields' => [
                    'PS_WEBHOOKS_ALERT_THRESHOLD' => [
                        'title' => $this->module->l('Alert after', 'AdminWebhooks'),
                        'type' => 'text',
                        'validation' => 'isUnsignedInt',
                        'cast' => 'intval',
                        'class' => 'fixed-width-sm',
                        'suffix' => $this->module->l('consecutive failures', 'AdminWebhooks'),
                        'desc' => $this->module->l('Sends an email when a webhook fails this many requests in a row (retries count). Sent once, until the webhook succeeds again. 0 = disabled.', 'AdminWebhooks'),
                    ],
                    'PS_WEBHOOKS_ALERT_EMAILS' => [
                        'title' => $this->module->l('Alert recipients', 'AdminWebhooks'),
                        'type' => 'text',
                        'class' => 'fixed-width-xxl',
                        'desc' => $this->module->l('Comma separated email addresses. Empty = the shop email.', 'AdminWebhooks'),
                    ],
                ],
                'submit' => ['title' => $this->module->l('Save', 'AdminWebhooks')],
            ],
            'import' => [
                'title' => $this->module->l('Import Webhooks', 'AdminWebhooks'),
                'icon' => 'icon-cogs',
                'fields' => [
                    'webhooks_import_json' => [
                        'title' => $this->module->l('JSON file', 'AdminWebhooks'),
                        'type' => 'file',
                        'name' => 'import_json',
                    ],
                ],
                'submit' => [
                    'title' => $this->module->l('Upload and Import', 'AdminWebhooks'),
                ],
            ],
        ];

        $this->actions_available[] = 'test';
        $this->addRowAction('test');
        $this->addRowAction('edit');
        $this->addRowAction('delete');
    }

    /**
     * List callback: readable actions
     */
    public function renderActions($value)
    {
        $labels = [
            'add' => $this->module->l('Created', 'AdminWebhooks'),
            'update' => $this->module->l('Updated', 'AdminWebhooks'),
            'delete' => $this->module->l('Deleted', 'AdminWebhooks'),
        ];

        return implode(', ', array_map(function ($a) use ($labels) {
            return isset($labels[$a]) ? $labels[$a] : $a;
        }, array_filter(explode(',', strtolower($value)))));
    }

    /**
     * List callback: entities separated by a comma and a space
     */
    public function renderEntities($value)
    {
        return Tools::safeOutput(implode(', ', array_filter(explode(',', $value))));
    }

    /**
     * The multiple selects (webhook_actions, webhook_entities) are posted as arrays:
     * store them as comma separated lists. They cannot be named "action" because the
     * admin controller uses that request parameter to choose the method to run.
     */
    protected function copyFromPost(&$object, $table)
    {
        parent::copyFromPost($object, $table);

        if (Tools::isSubmit('submitAdd' . $table) || Tools::isSubmit('submitAdd' . $table . 'AndStay')) {
            $object->action = Webhook::normalizeList(Tools::getValue('webhook_actions', []), true);
            $object->entity = Webhook::normalizeList(Tools::getValue('webhook_entities', []));
        }
    }

    /**
     * PrestaShop validates every field against the raw request (Tools::getValue). Since the
     * form fields are not named "action" / "entity", give it the converted values during
     * the validation only (the request parameter "action" must not exist when the
     * controller picks the process to run).
     */
    public function validateRules($class_name = false)
    {
        $submitted = Tools::isSubmit('submitAdd' . $this->table) || Tools::isSubmit('submitAdd' . $this->table . 'AndStay');
        if ($submitted) {
            $_POST['action'] = Webhook::normalizeList(Tools::getValue('webhook_actions', []), true);
            $_POST['entity'] = Webhook::normalizeList(Tools::getValue('webhook_entities', []));
        }

        try {
            return parent::validateRules($class_name);
        } finally {
            if ($submitted) {
                unset($_POST['action'], $_POST['entity']);
            }
        }
    }

    /**
     * Load the dropdown script
     */
    public function setMedia($isNewTheme = false)
    {
        parent::setMedia($isNewTheme);

        $path = $this->module->getPathUri() . 'views/';
        $this->addCSS($path . 'css/multiselect.css');
        $this->addJS($path . 'js/multiselect.js');
        Media::addJsDef(['pswhMultiselect' => [
            'placeholder' => $this->module->l('Select...', 'AdminWebhooks'),
            'selected' => $this->module->l('selected', 'AdminWebhooks'),
            'all' => $this->module->l('Select all', 'AdminWebhooks'),
            'none' => $this->module->l('Clear', 'AdminWebhooks'),
            'search' => $this->module->l('Search...', 'AdminWebhooks'),
        ]]);
    }

    /**
     * Pre-select the saved values in the multiple selects
     */
    public function renderForm()
    {
        $submitted = Tools::isSubmit('submitAdd' . $this->table) || Tools::isSubmit('submitAdd' . $this->table . 'AndStay');
        // The object is not loaded yet when the form is displayed
        $webhook = $this->loadObject(true);

        if ($submitted) {
            // Form redisplayed after a validation error: keep what was selected
            $actions = (array) Tools::getValue('webhook_actions', []);
            $entities = (array) Tools::getValue('webhook_entities', []);
        } elseif ($webhook && $webhook->id) {
            $actions = $webhook->getActions();
            $entities = $webhook->getEntities();
        } else {
            $actions = $entities = [];
        }

        // The form template looks the selected values up under the field name, "[]" included.
        // An empty list would make PrestaShop read a property that does not exist: use [''] instead.
        $this->fields_value['webhook_actions[]'] = $actions ?: [''];
        $this->fields_value['webhook_entities[]'] = $entities ?: [''];

        return parent::renderForm();
    }

    /**
     * Make sure the database and tabs are up to date before rendering
     */
    public function init()
    {
        $this->module->ensureSchema();
        // Fallback when no cron job is set up: send a few due retries when an admin opens this page
        if (Tools::getValue('action') !== 'test') {
            WebhookLog::processRetries(3);
        }

        parent::init();
    }

    /**
     * Initialize the page header toolbar
     */
    public function initPageHeaderToolbar()
    {
        parent::initPageHeaderToolbar();

        if ($this->display != 'edit' && $this->display != 'add') {
            $this->page_header_toolbar_btn['new_webhook'] = [
                'href' => self::$currentIndex . '&add' . $this->table . '&token=' . $this->token,
                'desc' => $this->module->l('Add new', 'AdminWebhooks'),
                'icon' => 'process-icon-new',
            ];

            $this->page_header_toolbar_btn['logs'] = [
                'href' => $this->context->link->getAdminLink('AdminWebhookLogs'),
                'desc' => $this->module->l('Logs', 'AdminWebhooks'),
                'icon' => 'process-icon-preview',
            ];

            $this->page_header_toolbar_btn['export_json'] = [
                'href' => self::$currentIndex . '&action=exportJson&token=' . $this->token,
                'desc' => $this->module->l('Export JSON', 'AdminWebhooks'),
                'icon' => 'process-icon-download',
            ];

            $this->page_header_toolbar_btn['delete_all'] = [
                'href' => self::$currentIndex . '&action=deleteAll&token=' . $this->token,
                'desc' => $this->module->l('Delete all', 'AdminWebhooks'),
                'icon' => 'process-icon-delete',
            ];
        }
    }

    /**
     * Display test link for a webhook
     *
     * @param string $token Security token
     * @param int $id Webhook ID
     * @param string|null $name Webhook name
     * @return string HTML content for the test link
     */
    public function displayTestLink($token, $id, $name = null)
    {
        $tpl = $this->createTemplate('helpers/list/list_action_default.tpl');
        if (!array_key_exists('Test', self::$cache_lang)) {
            self::$cache_lang['Test'] = $this->module->l('Test', 'AdminWebhooks');
        }

        $tpl->assign([
            'href' => $this->context->link->getAdminLink('AdminWebhooks') . '&' . $this->identifier . '=' . $id . '&action=test',
            'action' => self::$cache_lang['Test'],
            'id' => $id,
        ]);

        return $tpl->fetch();
    }

    /**
     * Process webhook test
     *
     * @return bool True if test succeeded, false otherwise
     */
    public function processTest()
    {
        if ($id = (int) Tools::getValue('id_webhook')) {
            $webhook = new Webhook($id);

            // A webhook can have several actions/entities: test with the first of each
            $entities = $webhook->getEntities();
            $actions = $webhook->getActions();
            $entity = $entities ? $entities[0] : '';
            if (!$entity || !class_exists($entity) || !is_subclass_of($entity, 'ObjectModel') || !$actions) {
                $this->errors[] = $this->module->l('Is not possible to test the connection to this URL', 'AdminWebhooks');

                return false;
            }
            $code = Ps_Webhooks::executeUrl($webhook->url, $actions[0], $entity, new $entity, true, $webhook->headers, (int) $webhook->id);
            $message = 'HTTP ' . $code;
            if (version_compare(_PS_VERSION_, '9.0', '<')) {
                $message = '<b>' . $message . '</b>';
            }

            if ($code >= 200 && $code < 300) {
                $this->confirmations[] = $this->module->l('Webhook connection tested', 'AdminWebhooks') . ': ' . $message;

                return true;
            } else {
                $this->errors[] = $this->module->l('Is not possible to connect to this URL', 'AdminWebhooks') . ': ' . $message;

                return false;
            }
        }

        $this->errors[] = $this->module->l('Is not possible to test the connection to this URL', 'AdminWebhooks');

        return false;
    }

    /**
     * Update options and preferences.
     *
     * @return bool True if test succeeded, false otherwise
     */
    public function processUpdateOptions()
    {
        $invalid = [];
        Webhook::parseHeaders(Tools::getValue('PS_WEBHOOKS_HEADERS'), $invalid);
        if ($invalid) {
            $this->errors[] = $this->module->l('Invalid HTTP header(s)', 'AdminWebhooks') . ': ' . Tools::safeOutput(implode(', ', $invalid));

            return false;
        }

        // The settings and the JSON import share the same form
        $saved = parent::processUpdateOptions();
        if (isset($_FILES['import_json']) && $_FILES['import_json']['error'] !== UPLOAD_ERR_NO_FILE) {
            return $this->processImportJson() && $saved;
        }

        return $saved;
    }

    /**
     * Delete all webhooks
     */
    public function processDeleteAll()
    {
        Webhook::deleteAll();

        $this->confirmations[] = $this->module->l('All webhooks deleted.', 'AdminWebhooks');
    }

    /**
     * Export webhooks config and download json file
     */
    public function processExportJson()
    {
        $webhooks = Db::getInstance()->executeS('SELECT * FROM ' . _DB_PREFIX_ . 'webhook');

        header('Content-Type: application/json');
        header('Content-Disposition: attachment; filename="webhooks.json"');
        echo json_encode($webhooks, JSON_PRETTY_PRINT);

        exit;
    }

    /**
     * Import webhooks config JSON file
     *
     * @return bool True if test succeeded, false otherwise
     */
    public function processImportJson()
    {
        if (!isset($_FILES['import_json']) || $_FILES['import_json']['error'] !== UPLOAD_ERR_OK) {
            $this->errors[] = $this->module->l('No file uploaded or invalid file.', 'AdminWebhooks');

            return false;
        }

        $data = file_get_contents($_FILES['import_json']['tmp_name']);
        $webhooks = json_decode($data, true);

        if (!is_array($webhooks)) {
            $this->errors[] = $this->module->l('Invalid JSON format.', 'AdminWebhooks');

            return false;
        }

        foreach ($webhooks as $w) {
            // An imported webhook is managed by hand: Iksir only replaces the ones it created
            unset($w['id_webhook'], $w['iksir_connection']);
            $webhook = new Webhook();
            $webhook->hydrate($w);
            if ($webhook->add()) {
                $webhook->registerHooks($this->module);
            }
        }

        $this->confirmations[] = $this->module->l('Webhooks imported successfully.', 'AdminWebhooks');

        return true;
    }

    /**
     * Before delete hook
     *
     * @param object $object Webhook object
     * @return bool True
     */
    protected function beforeDelete($object)
    {
        $object->unregisterHooks($this->module);
        return true;
    }

    /**
     * After add hook
     *
     * @param object $object Webhook object
     * @return bool True
     */
    protected function afterAdd($object)
    {
        $object->registerHooks($this->module);
        return true;
    }

    /**
     * After update hook
     *
     * @param object $object Webhook object
     * @return bool True
     */
    protected function afterUpdate($object)
    {
        $object->registerHooks($this->module);
        return true;
    }
}
