<?php
/**
 * PrestaShop Webhooks - Iksir configuration API
 *
 * @author    Experto PrestaShop <https://www.youtube.com/@ExpertoPrestaShop>
 * @license   https://opensource.org/licenses/AFL-3.0  Academic Free License ("AFL") v. 3.0
 */

namespace ExpertoPrestaShop\Webhooks\Iksir;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Command: replace all the webhooks managed by an Iksir connection.
 * A missing key or list stays null, so that it is refused instead of clearing the configuration.
 */
class SaveIksirConfigurationCommand
{
    /** @var string */
    private $connectionId;

    /** @var string|null */
    private $apiKey;

    /** @var array|null */
    private $webhooks;

    public function __construct(string $connectionId, ?string $apiKey = null, ?array $webhooks = null)
    {
        $this->connectionId = $connectionId;
        $this->apiKey = $apiKey;
        $this->webhooks = $webhooks;
    }

    public function getConnectionId(): string
    {
        return $this->connectionId;
    }

    public function getApiKey(): ?string
    {
        return $this->apiKey;
    }

    public function getWebhooks(): ?array
    {
        return $this->webhooks;
    }
}
