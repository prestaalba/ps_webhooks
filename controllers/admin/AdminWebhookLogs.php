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
 * Admin controller to browse the webhook delivery logs
 */
class AdminWebhookLogsController extends ModuleAdminController
{
    public function __construct()
    {
        $this->table = 'webhook_log';
        $this->identifier = 'id_webhook_log';
        $this->className = 'WebhookLog';
        $this->context = Context::getContext();
        $this->lang = false;
        $this->allow_export = false;
        $this->bootstrap = true;
        $this->list_no_link = true;
        $this->_defaultOrderBy = 'date_add';
        $this->_defaultOrderWay = 'DESC';

        parent::__construct();

        $this->bulk_actions = [
            'delete' => ['text' => $this->module->l('Delete selected', 'AdminWebhookLogs'), 'confirm' => $this->module->l('Delete selected items?', 'AdminWebhookLogs')],
        ];

        $this->fields_list = [
            'id_webhook_log' => ['title' => $this->module->l('ID', 'AdminWebhookLogs'), 'align' => 'center', 'class' => 'fixed-width-xs'],
            'date_add' => ['title' => $this->module->l('Date', 'AdminWebhookLogs'), 'type' => 'datetime', 'align' => 'left'],
            'action' => ['title' => $this->module->l('Action', 'AdminWebhookLogs'), 'filter_key' => 'a!action'],
            'entity' => ['title' => $this->module->l('Entity', 'AdminWebhookLogs'), 'filter_key' => 'a!entity'],
            'url' => ['title' => $this->module->l('URL', 'AdminWebhookLogs'), 'orderby' => false],
            'test' => ['title' => $this->module->l('Test', 'AdminWebhookLogs'), 'type' => 'bool', 'align' => 'center', 'orderby' => false, 'class' => 'fixed-width-xs'],
            'http_code' => [
                'title' => $this->module->l('Status', 'AdminWebhookLogs'),
                'align' => 'center',
                'callback' => 'renderStatus',
                'class' => 'fixed-width-sm',
            ],
            'duration' => ['title' => $this->module->l('Time (ms)', 'AdminWebhookLogs'), 'align' => 'right', 'class' => 'fixed-width-sm'],
            'attempt' => ['title' => $this->module->l('Attempt', 'AdminWebhookLogs'), 'align' => 'center', 'class' => 'fixed-width-xs', 'orderby' => false],
            'next_retry' => ['title' => $this->module->l('Next retry', 'AdminWebhookLogs'), 'type' => 'datetime', 'align' => 'left', 'orderby' => false, 'search' => false],
        ];

        $this->fields_options = [
            'logs' => [
                'title' => $this->module->l('Logs', 'AdminWebhookLogs'),
                'icon' => 'icon-list',
                'fields' => [
                    'PS_WEBHOOKS_LOG_ENABLED' => [
                        'title' => $this->module->l('Enable logs', 'AdminWebhookLogs'),
                        'type' => 'bool',
                        'validation' => 'isBool',
                        'cast' => 'intval',
                    ],
                    'PS_WEBHOOKS_LOG_RETENTION' => [
                        'title' => $this->module->l('Keep logs for', 'AdminWebhookLogs'),
                        'type' => 'text',
                        'validation' => 'isUnsignedInt',
                        'cast' => 'intval',
                        'class' => 'fixed-width-sm',
                        'suffix' => $this->module->l('days', 'AdminWebhookLogs'),
                        'desc' => $this->module->l('0 = keep forever. Older logs are purged automatically.', 'AdminWebhookLogs'),
                    ],
                    'PS_WEBHOOKS_MAX_BODY' => [
                        'title' => $this->module->l('Max stored request size', 'AdminWebhookLogs'),
                        'type' => 'text',
                        'validation' => 'isUnsignedInt',
                        'cast' => 'intval',
                        'class' => 'fixed-width-sm',
                        'suffix' => 'KB',
                        'desc' => $this->module->l('Larger request bodies are truncated in the log (and cannot be resent).', 'AdminWebhookLogs'),
                    ],
                    'PS_WEBHOOKS_MAX_RESPONSE' => [
                        'title' => $this->module->l('Max stored response size', 'AdminWebhookLogs'),
                        'type' => 'text',
                        'validation' => 'isUnsignedInt',
                        'cast' => 'intval',
                        'class' => 'fixed-width-sm',
                        'suffix' => 'KB',
                        'desc' => $this->module->l('Larger responses are truncated in the log.', 'AdminWebhookLogs'),
                    ],
                    'PS_WEBHOOKS_MASKED_HEADERS' => [
                        'title' => $this->module->l('Masked header keywords', 'AdminWebhookLogs'),
                        'type' => 'text',
                        'class' => 'fixed-width-xxl',
                        'desc' => $this->module->l('Headers whose name contains one of these words are shown as *** in the logs.', 'AdminWebhookLogs'),
                    ],
                ],
                'submit' => ['title' => $this->module->l('Save', 'AdminWebhookLogs')],
            ],
        ];

        $this->actions_available[] = 'resend';
        $this->addRowAction('resend');
        $this->addRowAction('view');
        $this->addRowAction('delete');
    }

    public function initPageHeaderToolbar()
    {
        parent::initPageHeaderToolbar();

        $this->page_header_toolbar_btn['webhooks'] = [
            'href' => $this->context->link->getAdminLink('AdminWebhooks'),
            'desc' => $this->module->l('Webhooks and settings', 'AdminWebhookLogs'),
            'icon' => 'process-icon-back',
        ];
        if ($this->display != 'view') {
            $this->page_header_toolbar_btn['clear_logs'] = [
                'href' => self::$currentIndex . '&action=clearLogs&token=' . $this->token,
                'desc' => $this->module->l('Clear all logs', 'AdminWebhookLogs'),
                'icon' => 'process-icon-delete',
            ];
        }
    }

    public function init()
    {
        $this->module->ensureSchema();
        // Fallback when no cron job is set up: send a few due retries when an admin opens this page
        if (Tools::getValue('action') !== 'resend') {
            WebhookLog::processRetries(3);
        }

        parent::init();
    }

    /**
     * Display the "Resend" row action (available for every status)
     */
    public function displayResendLink($token, $id, $name = null)
    {
        $tpl = $this->createTemplate('helpers/list/list_action_default.tpl');
        $tpl->assign([
            'href' => self::$currentIndex . '&' . $this->identifier . '=' . (int) $id . '&action=resend&token=' . ($token ?: $this->token),
            'action' => $this->module->l('Resend', 'AdminWebhookLogs'),
            'id' => $id,
            'icon' => 'icon-refresh',
        ]);

        return $tpl->fetch();
    }

    /**
     * Send again the request of a log, whatever its status
     */
    public function processResend()
    {
        $code = WebhookLog::resend((int) Tools::getValue('id_webhook_log'), true);

        if ($code === false) {
            $this->errors[] = $this->module->l('This request cannot be resent (webhook deleted, or the logged body was truncated).', 'AdminWebhookLogs');
        } elseif ($code >= 200 && $code < 300) {
            $this->confirmations[] = $this->module->l('Request resent', 'AdminWebhookLogs') . ': HTTP ' . $code;
        } else {
            $this->errors[] = $this->module->l('Request resent but the webhook did not answer with a success status', 'AdminWebhookLogs') . ': HTTP ' . $code;
        }
    }

    /**
     * Callback: HTTP status badge
     */
    public function renderStatus($code, $row)
    {
        $code = (int) $code;
        if ($code === WebhookLog::STATUS_PENDING) {
            return '<span class="badge badge-info">' . $this->module->l('Pending', 'AdminWebhookLogs') . '</span>';
        }
        if ($code >= 200 && $code < 300) {
            $class = 'success';
        } elseif ($code >= 300 && $code < 400) {
            $class = 'warning';
        } else {
            $class = 'danger';
        }

        return '<span class="badge badge-' . $class . '">' . ($code ?: $this->module->l('Failed', 'AdminWebhookLogs')) . '</span>';
    }

    public function processClearLogs()
    {
        WebhookLog::deleteAll();
        $this->confirmations[] = $this->module->l('All logs deleted.', 'AdminWebhookLogs');
    }

    /**
     * Detail page: request headers/body sent and response received
     */
    public function renderView()
    {
        $log = new WebhookLog((int) Tools::getValue('id_webhook_log'));
        if (!Validate::isLoadedObject($log)) {
            $this->errors[] = $this->module->l('Log not found.', 'AdminWebhookLogs');

            return $this->renderList();
        }

        $pretty = function ($json) {
            $decoded = json_decode((string) $json);

            return $decoded === null ? (string) $json : json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        };

        $this->context->smarty->assign([
            'log' => $log,
            'request_body' => $pretty($log->request_body),
            'response_body' => $pretty($log->response_body),
            'back_url' => $this->context->link->getAdminLink('AdminWebhookLogs'),
            'resend_url' => self::$currentIndex . '&id_webhook_log=' . (int) $log->id . '&action=resend&token=' . $this->token,
        ]);

        return $this->context->smarty->fetch(_PS_MODULE_DIR_ . $this->module->name . '/views/templates/admin/log_view.tpl');
    }
}
