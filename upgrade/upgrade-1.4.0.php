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

if (!function_exists('upgrade_module_1_4_0')) {
/**
 * Add the column that tells which Iksir connection manages a webhook (NULL = created by hand)
 *
 * @param Ps_Webhooks $module
 * @return bool
 */
function upgrade_module_1_4_0($module)
{
    $table = '`' . _DB_PREFIX_ . 'webhook`';
    if (Db::getInstance()->executeS('SHOW COLUMNS FROM ' . $table . ' LIKE "iksir_connection"', true, false)) {
        return true;
    }

    return Db::getInstance()->execute('ALTER TABLE ' . $table . '
        ADD `iksir_connection` varchar(64) DEFAULT NULL,
        ADD KEY `iksir_connection` (`iksir_connection`)');
}
}
