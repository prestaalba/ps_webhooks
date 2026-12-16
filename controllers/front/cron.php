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
 * Cron endpoint: sends the webhook retries that are due
 */
class Ps_WebhooksCronModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    public function display()
    {
        header('Content-Type: application/json');

        if (!hash_equals(WebhookLog::getCronToken(), (string) Tools::getValue('token'))) {
            header('HTTP/1.1 403 Forbidden');
            echo json_encode(['success' => false, 'error' => 'Invalid token']);
            exit;
        }

        echo json_encode(['success' => true, 'retried' => WebhookLog::processRetries()]);
        exit;
    }
}
