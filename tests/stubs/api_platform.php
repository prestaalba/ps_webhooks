<?php
/**
 * Stand-ins for the API Platform / PrestaShop 9 attributes: they only keep their named arguments.
 */

namespace ApiPlatform\Metadata {
    #[\Attribute(\Attribute::TARGET_CLASS)]
    class ApiResource
    {
        public $args;

        public function __construct(...$args)
        {
            $this->args = $args;
        }
    }

    #[\Attribute(\Attribute::TARGET_PROPERTY)]
    class ApiProperty
    {
        public function __construct(...$args)
        {
        }
    }
}

namespace PrestaShopBundle\ApiPlatform\Metadata {
    class CQRSGet
    {
        public $args;

        public function __construct(...$args)
        {
            $this->args = $args;
        }
    }

    class CQRSUpdate extends CQRSGet
    {
    }
}
