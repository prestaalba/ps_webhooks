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
                    'name' => 'action',
                    'required' => true,
                    'multiple' => true,
                    'size' => 3,
                    'desc' => $this->module->l('Select one or several actions (Ctrl/Cmd + click).', 'AdminWebhooks'),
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
                    'name' => 'entity',
                    'required' => true,
                    'multiple' => true,
                    'size' => 12,
                    'desc' => $this->module->l('Select one or several entities (Ctrl/Cmd + click).', 'AdminWebhooks'),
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
                    'desc' => $this->module->l('Optional HTTP headers for this webhook, one per line, in the format "Name: value" (e.g. Authorization: Bearer YOUR_TOKEN, Host: api.example.com). They are added to the default headers (Webhook logs > Settings) and override those with the same name; use an empty value (e.g. "X-Api-Key:") to remove a default header. Values can contain placeholders: {{shop_url}}, {{shop_domain}}, {{shop_name}}, {{entity}}, {{entity_id}}, {{action}}, {{webhook_id}}, {{attempt}}, {{timestamp}}, {{date}}.', 'AdminWebhooks'),
                ],
                [
                    'type' => 'text',
                    'label' => $this->module->l('Response timeout', 'AdminWebhooks'),
                    'name' => 'timeout',
                    'class' => 'fixed-width-sm',
                    'suffix' => $this->module->l('seconds', 'AdminWebhooks'),
                    'desc' => $this->module->l('Leave empty to use the global setting (Webhook logs > Settings).', 'AdminWebhooks'),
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
            'import' => [
                'title' => $this->module->l('Import Webhooks', 'AdminWebhooks'),
                'icon' => 'icon-cogs',
                'fields' => [
                    'webhooks_import_json' => [
                        'title' => $this->module->l('JSON file', 'AdminWebhooks'),
                        'type' => 'file',
                        'name' => 'import_json',
                        'required' => true,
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
     * Multiple selects are posted as arrays: store them as comma separated lists
     */
    public function postProcess()
    {
        foreach (['action', 'entity'] as $field) {
            if (isset($_POST[$field]) && is_array($_POST[$field])) {
                $_POST[$field] = Webhook::normalizeList($_POST[$field], $field === 'action');
            }
        }

        return parent::postProcess();
    }

    /**
     * Pre-select the saved values in the multiple selects
     */
    public function renderForm()
    {
        if ($this->object && $this->object->id) {
            $this->fields_value['action'] = $this->object->getActions();
            $this->fields_value['entity'] = $this->object->getEntities();
        } else {
            $this->fields_value['action'] = [];
            $this->fields_value['entity'] = [];
        }

        return parent::renderForm();
    }

    /**
     * Make sure the database and tabs are up to date before rendering
     */
    public function init()
    {
        $this->module->ensureSchema();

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
        return $this->processImportJson();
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
            unset($w['id_webhook']);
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
