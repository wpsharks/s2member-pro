<?php

// File generated from our OpenAPI spec

namespace S2MemberPro\Stripe\Service\Radar;

class RadarServiceFactory extends \S2MemberPro\Stripe\Service\AbstractServiceFactory
{
    private static $classMap = [
        'earlyFraudWarnings' => EarlyFraudWarningService::class,
        'paymentEvaluations' => PaymentEvaluationService::class,
        'valueListItems' => ValueListItemService::class,
        'valueLists' => ValueListService::class,
    ];

    protected function getServiceClass($name)
    {
        return \array_key_exists($name, self::$classMap) ? self::$classMap[$name] : null;
    }
}
