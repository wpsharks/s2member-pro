<?php

// File generated from our OpenAPI spec

namespace S2MemberPro\Stripe\Service\Apps;

class AppsServiceFactory extends \S2MemberPro\Stripe\Service\AbstractServiceFactory
{
    private static $classMap = [
        'secrets' => SecretService::class,
    ];

    protected function getServiceClass($name)
    {
        return \array_key_exists($name, self::$classMap) ? self::$classMap[$name] : null;
    }
}
