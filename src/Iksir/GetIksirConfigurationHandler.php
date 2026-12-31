<?php
/**
 * PrestaShop Webhooks - Iksir configuration API
 *
 * @author    Experto PrestaShop <https://www.youtube.com/@ExpertoPrestaShop>
 * @license   https://opensource.org/licenses/AFL-3.0  Academic Free License ("AFL") v. 3.0
 */

namespace ExpertoPrestaShop\Webhooks\Iksir;

use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsQueryHandler;

if (!defined('_PS_VERSION_')) {
    exit;
}

#[AsQueryHandler]
class GetIksirConfigurationHandler
{
    public function handle(GetIksirConfiguration $query): array
    {
        $store = new IksirConfigurationStore(\Module::getInstanceByName('ps_webhooks'));

        return $store->read($query->getConnectionId());
    }
}
