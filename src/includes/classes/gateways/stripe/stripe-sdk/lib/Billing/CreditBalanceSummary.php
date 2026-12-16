<?php

// File generated from our OpenAPI spec

namespace S2MemberPro\Stripe\Billing;

class CreditBalanceSummary extends \S2MemberPro\Stripe\SingletonApiResource
{
    const OBJECT_NAME = 'billing.credit_balance_summary';

    public static function retrieve($opts = null)
    {
        $opts = \S2MemberPro\Stripe\Util\RequestOptions::parse($opts);
        $instance = new static(null, $opts);
        $instance->refresh();

        return $instance;
    }
}
