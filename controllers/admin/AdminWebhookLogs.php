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
            'delivery' => [
                'title' => $this->module->l('Delivery', 'AdminWebhookLogs'),
                'icon' => 'icon-cogs',
                'fields' => [
                    'PS_WEBHOOKS_HEADERS' => [
                        'title' => $this->module->l('Default headers', 'AdminWebhookLogs'),
                        'type' => 'textarea',
                        'cols' => 70,
                        'rows' => 4,
                        'desc' => $this->module->l('Headers sent with every webhook, one "Name: value" per line (e.g. X-Api-Key: abc123). Each webhook can override them with its own headers; a header with an empty value (e.g. "X-Api-Key:") removes the default one for that webhook. Placeholders: {{shop_url}}, {{shop_domain}}, {{shop_name}}, {{entity}}, {{entity_id}}, {{action}}, {{webhook_id}}, {{attempt}}, {{timestamp}}, {{date}}.', 'AdminWebhookLogs'),
                    ],
                    'PS_WEBHOOKS_DELIVERY' => [
                        'title' => $this->module->l('Delivery mode', 'AdminWebhookLogs'),
                        'type' => 'select',
                        'cast' => 'intval',
                        'identifier' => 'id',
                        'list' => [
                            ['id' => 1, 'name' => $this->module->l('After the response (does not slow the shop)', 'AdminWebhookLogs')],
                            ['id' => 2, 'name' => $this->module->l('Queue, sent by cron (requires the cron job)', 'AdminWebhookLogs')],
                            ['id' => 0, 'name' => $this->module->l('Immediately (the shop waits for the response)', 'AdminWebhookLogs')],
                        ],
                        'desc' => $this->module->l('"After the response" sends the webhook once the page has been delivered to the visitor (best with PHP-FPM). "Queue" stores the request and sends it from the cron URL; it needs logs enabled. Test and Resend are always immediate.', 'AdminWebhookLogs'),
                    ],
                    'PS_WEBHOOKS_TIMEOUT' => [
                        'title' => $this->module->l('Response timeout', 'AdminWebhookLogs'),
                        'type' => 'text',
                        'validation' => 'isUnsignedInt',
                        'cast' => 'intval',
                        'class' => 'fixed-width-sm',
                        'suffix' => $this->module->l('seconds', 'AdminWebhookLogs'),
                        'desc' => $this->module->l('Seconds to wait for the response. The shop waits this long on each send, so keep it as low as your endpoint allows. Can be overridden per webhook.', 'AdminWebhookLogs'),
                    ],
                    'PS_WEBHOOKS_CONNECT_TIMEOUT' => [
                        'title' => $this->module->l('Connection timeout', 'AdminWebhookLogs'),
                        'type' => 'text',
                        'validation' => 'isUnsignedInt',
                        'cast' => 'intval',
                        'class' => 'fixed-width-sm',
                        'suffix' => $this->module->l('seconds', 'AdminWebhookLogs'),
                        'desc' => $this->module->l('Seconds allowed to connect to the target.', 'AdminWebhookLogs'),
                    ],
                    'PS_WEBHOOKS_FOLLOW_REDIRECTS' => [
                        'title' => $this->module->l('Follow redirects', 'AdminWebhookLogs'),
                        'type' => 'bool',
                        'validation' => 'isBool',
                        'cast' => 'intval',
                        'desc' => $this->module->l('If enabled, the body and headers (including tokens) are also sent to the redirect target.', 'AdminWebhookLogs'),
                    ],
                    'PS_WEBHOOKS_SSL_VERIFY' => [
                        'title' => $this->module->l('Verify SSL certificate', 'AdminWebhookLogs'),
                        'type' => 'select',
                        'cast' => 'intval',
                        'identifier' => 'id',
                        'list' => [['id' => 0, 'name' => $this->module->l('Auto', 'AdminWebhookLogs')], ['id' => 1, 'name' => $this->module->l('Always', 'AdminWebhookLogs')], ['id' => 2, 'name' => $this->module->l('Never', 'AdminWebhookLogs')]],
                        'desc' => $this->module->l('Auto verifies the certificate only when the shop itself uses HTTPS.', 'AdminWebhookLogs'),
                    ],
                    'PS_WEBHOOKS_EXCLUDED_FIELDS' => [
                        'title' => $this->module->l('Fields never sent', 'AdminWebhookLogs'),
                        'type' => 'text',
                        'class' => 'fixed-width-xxl',
                        'desc' => $this->module->l('Comma separated entity fields removed from the payload (e.g. passwd, secure_key, password).', 'AdminWebhookLogs'),
                    ],
                ],
                'submit' => ['title' => $this->module->l('Save', 'AdminWebhookLogs')],
            ],
            'retries' => [
                'title' => $this->module->l('Retries', 'AdminWebhookLogs'),
                'icon' => 'icon-refresh',
                'fields' => [
                    'PS_WEBHOOKS_MAX_RETRIES' => [
                        'title' => $this->module->l('Automatic retries', 'AdminWebhookLogs'),
                        'type' => 'text',
                        'validation' => 'isUnsignedInt',
                        'cast' => 'intval',
                        'class' => 'fixed-width-sm',
                        'suffix' => $this->module->l('times', 'AdminWebhookLogs'),
                        'desc' => $this->module->l('Retries are sent by calling this URL from a cron job, e.g. every minute:', 'AdminWebhookLogs') . '<br><code>' . Tools::safeOutput($this->context->link->getModuleLink($this->module->name, 'cron', ['token' => WebhookLog::getCronToken()])) . '</code>' . '<br>' . $this->module->l('0 = disabled. Can be overridden per webhook.', 'AdminWebhookLogs'),
                    ],
                    'PS_WEBHOOKS_RETRY_DELAYS' => [
                        'title' => $this->module->l('Delays between retries', 'AdminWebhookLogs'),
                        'type' => 'text',
                        'class' => 'fixed-width-xxl',
                        'desc' => $this->module->l('Minutes to wait before each retry, comma separated (the last value is reused). Example: 1,5,30,120,360', 'AdminWebhookLogs'),
                    ],
                    'PS_WEBHOOKS_RETRY_CODES' => [
                        'title' => $this->module->l('Retry on', 'AdminWebhookLogs'),
                        'type' => 'text',
                        'class' => 'fixed-width-xxl',
                        'desc' => $this->module->l('HTTP codes that trigger a retry, comma separated. Use Nxx for a class and 0 for connection errors and timeouts. Example: 0,408,429,5xx', 'AdminWebhookLogs'),
                    ],
                    'PS_WEBHOOKS_CRON_BATCH' => [
                        'title' => $this->module->l('Retries per cron run', 'AdminWebhookLogs'),
                        'type' => 'text',
                        'validation' => 'isUnsignedInt',
                        'cast' => 'intval',
                        'class' => 'fixed-width-sm',
                        'desc' => $this->module->l('Maximum number of retries sent each time the cron URL is called.', 'AdminWebhookLogs'),
                    ],
                ],
                'submit' => ['title' => $this->module->l('Save', 'AdminWebhookLogs')],
            ],
            'alerts' => [
                'title' => $this->module->l('Alerts', 'AdminWebhookLogs'),
                'icon' => 'icon-envelope',
                'fields' => [
                    'PS_WEBHOOKS_ALERT_THRESHOLD' => [
                        'title' => $this->module->l('Alert after', 'AdminWebhookLogs'),
                        'type' => 'text',
                        'validation' => 'isUnsignedInt',
                        'cast' => 'intval',
                        'class' => 'fixed-width-sm',
                        'suffix' => $this->module->l('consecutive failures', 'AdminWebhookLogs'),
                        'desc' => $this->module->l('Sends an email when a webhook fails this many requests in a row (retries count). Sent once, until the webhook succeeds again. 0 = disabled.', 'AdminWebhookLogs'),
                    ],
                    'PS_WEBHOOKS_ALERT_EMAILS' => [
                        'title' => $this->module->l('Alert recipients', 'AdminWebhookLogs'),
                        'type' => 'text',
                        'class' => 'fixed-width-xxl',
                        'desc' => $this->module->l('Comma separated email addresses. Empty = the shop email.', 'AdminWebhookLogs'),
                    ],
                ],
                'submit' => ['title' => $this->module->l('Save', 'AdminWebhookLogs')],
            ],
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
            'desc' => $this->module->l('Webhooks', 'AdminWebhookLogs'),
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

    /**
     * Validate the default headers before saving the settings
     */
    public function processUpdateOptions()
    {
        $invalid = [];
        Webhook::parseHeaders(Tools::getValue('PS_WEBHOOKS_HEADERS'), $invalid);
        if ($invalid) {
            $this->errors[] = $this->module->l('Invalid HTTP header(s)', 'AdminWebhookLogs') . ': ' . Tools::safeOutput(implode(', ', $invalid));

            return false;
        }

        return parent::processUpdateOptions();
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
