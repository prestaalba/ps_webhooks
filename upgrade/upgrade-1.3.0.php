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

if (!function_exists('upgrade_module_1_3_0')) {
/**
 * Add the custom headers column, the delivery logs table and the logs tab
 *
 * @param Ps_Webhooks $module
 * @return bool
 */
function upgrade_module_1_3_0($module)
{
    $ok = true;

    $exists = Db::getInstance()->executeS('SHOW COLUMNS FROM `' . _DB_PREFIX_ . 'webhook` LIKE "headers"');
    if (!$exists) {
        $ok = Db::getInstance()->execute('ALTER TABLE `' . _DB_PREFIX_ . 'webhook` ADD `headers` text NULL AFTER `url`');
    }

    $webhook_table = '`' . _DB_PREFIX_ . 'webhook`';
    if (!Db::getInstance()->executeS('SHOW COLUMNS FROM ' . $webhook_table . ' LIKE "timeout"')) {
        $ok = Db::getInstance()->execute('ALTER TABLE ' . $webhook_table . '
            ADD `timeout` varchar(5) NULL AFTER `headers`,
            ADD `max_retries` varchar(3) NULL AFTER `timeout`') && $ok;
    }

    // Webhooks can listen to several actions and entities (comma separated lists)
    foreach (Db::getInstance()->executeS('SHOW COLUMNS FROM ' . $webhook_table) as $column) {
        if ($column['Field'] === 'action' && stripos($column['Type'], 'varchar(30)') === false) {
            $ok = Db::getInstance()->execute('ALTER TABLE ' . $webhook_table . ' MODIFY `action` varchar(30) NOT NULL') && $ok;
        }
        if ($column['Field'] === 'entity' && stripos($column['Type'], 'text') === false) {
            $ok = Db::getInstance()->execute('ALTER TABLE ' . $webhook_table . ' MODIFY `entity` text NOT NULL') && $ok;
        }
    }

    $ok = Ps_Webhooks::createLogTable() && $ok;

    // Clear zero dates that made successful requests look like pending retries
    if (Db::getInstance()->executeS('SHOW COLUMNS FROM `' . _DB_PREFIX_ . 'webhook_log` LIKE "next_retry"')) {
        Db::getInstance()->execute('UPDATE `' . _DB_PREFIX_ . 'webhook_log` SET next_retry = NULL WHERE next_retry < "1000-01-01"');
    }

    // Columns added after the first 1.3.0 build (retries)
    $log_table = '`' . _DB_PREFIX_ . 'webhook_log`';
    if (!Db::getInstance()->executeS('SHOW COLUMNS FROM ' . $log_table . ' LIKE "attempt"')) {
        $ok = Db::getInstance()->execute('ALTER TABLE ' . $log_table . '
            ADD `attempt` tinyint(3) unsigned NOT NULL DEFAULT 1 AFTER `duration`,
            ADD `id_origin` int(10) unsigned NOT NULL DEFAULT 0 AFTER `attempt`,
            ADD `next_retry` datetime DEFAULT NULL AFTER `id_origin`,
            ADD KEY `next_retry` (`next_retry`)') && $ok;
    }
    $ok = $module->installTab('AdminWebhookLogs', $module->l('Webhook logs')) && $ok;

    return $ok;
}
}
