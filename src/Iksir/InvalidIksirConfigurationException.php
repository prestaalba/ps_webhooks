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
 * The configuration sent by Iksir is not valid (HTTP 422): nothing has been changed
 */
class InvalidIksirConfigurationException extends \InvalidArgumentException
{
}
