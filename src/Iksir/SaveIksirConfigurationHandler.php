<?php
/**
 * PrestaShop Webhooks - Iksir configuration API
 *
 * @author    Experto PrestaShop <https://www.youtube.com/@ExpertoPrestaShop>
 * @license   https://opensource.org/licenses/AFL-3.0  Academic Free License ("AFL") v. 3.0
 */

namespace ExpertoPrestaShop\Webhooks\Iksir;

use PrestaShop\PrestaShop\Core\CommandBus\Attributes\AsCommandHandler;

if (!defined('_PS_VERSION_')) {
    exit;
}

#[AsCommandHandler]
class SaveIksirConfigurationHandler
{
    public function handle(SaveIksirConfigurationCommand $command): void
    {
        $store = new IksirConfigurationStore(\Module::getInstanceByName('ps_webhooks'));
        $store->replace($command->getConnectionId(), $command->getApiKey(), $command->getWebhooks());
    }
}
