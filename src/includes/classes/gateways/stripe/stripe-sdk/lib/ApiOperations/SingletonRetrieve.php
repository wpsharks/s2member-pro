<?php

namespace S2MemberPro\Stripe\ApiOperations;

trait SingletonRetrieve
{
    public static function retrieve($opts = null)
    {
        $opts = \S2MemberPro\Stripe\Util\RequestOptions::parse($opts);
        $instance = new static(null, $opts);
        $instance->refresh();

        return $instance;
    }
}
