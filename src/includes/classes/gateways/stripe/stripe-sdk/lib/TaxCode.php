<?php

// File generated from our OpenAPI spec

namespace S2MemberPro\Stripe;

class TaxCode extends ApiResource
{
    const OBJECT_NAME = 'tax_code';

    public static function all($params = null, $opts = null)
    {
        $url = static::classUrl();

        return static::_requestPage($url, Collection::class, $params, $opts);
    }

    public static function retrieve($id, $opts = null)
    {
        $opts = Util\RequestOptions::parse($opts);
        $instance = new static($id, $opts);
        $instance->refresh();

        return $instance;
    }
}
