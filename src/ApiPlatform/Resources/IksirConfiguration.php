<?php
/**
 * PrestaShop Webhooks - Iksir configuration API
 *
 * @author    Experto PrestaShop <https://www.youtube.com/@ExpertoPrestaShop>
 * @license   https://opensource.org/licenses/AFL-3.0  Academic Free License ("AFL") v. 3.0
 */

declare(strict_types=1);

namespace ExpertoPrestaShop\Webhooks\ApiPlatform\Resources;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ExpertoPrestaShop\Webhooks\Iksir\GetIksirConfiguration;
use ExpertoPrestaShop\Webhooks\Iksir\InvalidIksirConfigurationException;
use ExpertoPrestaShop\Webhooks\Iksir\SaveIksirConfigurationCommand;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSGet;
use PrestaShopBundle\ApiPlatform\Metadata\CQRSUpdate;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * /admin-api/ps-webhooks/iksir/{connectionId}: webhooks managed by one Iksir connection.
 *
 * Scopes: PrestaShop accepts a client that has any of the listed ones. The core scopes module_read and
 * module_write are listed because a client that installs this module cannot have its own scopes yet, and
 * PrestaShop forbids a client to give itself a scope: Iksir can so install and configure in one go.
 *
 * Do not add an index.php in this folder: API Platform includes every PHP file it finds here,
 * and the redirect + exit of the usual index.php would break the whole Admin API.
 */
#[ApiResource(
    operations: [
        new CQRSGet(
            uriTemplate: '/ps-webhooks/iksir/{connectionId}',
            requirements: ['connectionId' => '[A-Za-z0-9_-]{1,64}'],
            CQRSQuery: GetIksirConfiguration::class,
            scopes: ['ps_webhooks_read', 'module_read'],
        ),
        new CQRSUpdate(
            uriTemplate: '/ps-webhooks/iksir/{connectionId}',
            requirements: ['connectionId' => '[A-Za-z0-9_-]{1,64}'],
            read: false,
            CQRSCommand: SaveIksirConfigurationCommand::class,
            CQRSQuery: GetIksirConfiguration::class,
            scopes: ['ps_webhooks_write', 'module_write'],
        ),
    ],
    exceptionToStatus: [InvalidIksirConfigurationException::class => 422],
)]
class IksirConfiguration
{
    #[ApiProperty(identifier: true)]
    public string $connectionId;

    /** Sent by Iksir only: the configuration that is read never contains it */
    public ?string $apiKey = null;

    /** Returned only */
    public ?bool $apiKeyDefined = null;

    /** Returned only */
    public ?string $moduleVersion = null;

    /** Complete list of {url, entities: [], actions: [], active, headers: {name: value}} */
    public ?array $webhooks = null;
}
