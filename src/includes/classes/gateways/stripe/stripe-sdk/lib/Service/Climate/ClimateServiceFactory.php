<?php

// File generated from our OpenAPI spec

namespace S2MemberPro\Stripe\Service\Climate;

class ClimateServiceFactory extends \S2MemberPro\Stripe\Service\AbstractServiceFactory
{
    private static $classMap = [
        'orders' => OrderService::class,
        'products' => ProductService::class,
        'suppliers' => SupplierService::class,
    ];

    protected function getServiceClass($name)
    {
        return \array_key_exists($name, self::$classMap) ? self::$classMap[$name] : null;
    }
}
