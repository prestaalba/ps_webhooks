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
 * Query: webhooks managed by an Iksir connection
 */
class GetIksirConfiguration
{
    /** @var string */
    private $connectionId;

    public function __construct(string $connectionId)
    {
        $this->connectionId = $connectionId;
    }

    public function getConnectionId(): string
    {
        return $this->connectionId;
    }
}
