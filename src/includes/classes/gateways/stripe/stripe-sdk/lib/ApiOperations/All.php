<?php

namespace S2MemberPro\Stripe\ApiOperations;

trait All
{
    public static function all($params = null, $opts = null)
    {
        $url = static::classUrl();

        return static::_requestPage($url, \S2MemberPro\Stripe\Collection::class, $params, $opts);
    }
}
