<?php

// File generated from our OpenAPI spec

namespace S2MemberPro\Stripe\Terminal;

class ConnectionToken extends \S2MemberPro\Stripe\ApiResource
{
    const OBJECT_NAME = 'terminal.connection_token';

    public static function create($params = null, $options = null)
    {
        self::_validateParams($params);
        $url = static::classUrl();

        list($response, $opts) = static::_staticRequest('post', $url, $params, $options);
        $obj = \S2MemberPro\Stripe\Util\Util::convertToStripeObject($response->json, $opts);
        $obj->setLastResponse($response);

        return $obj;
    }
}
