<?php

// File generated from our OpenAPI spec

namespace S2MemberPro\Stripe;

class CustomerSession extends ApiResource
{
    const OBJECT_NAME = 'customer_session';

    public static function create($params = null, $options = null)
    {
        self::_validateParams($params);
        $url = static::classUrl();

        list($response, $opts) = static::_staticRequest('post', $url, $params, $options);
        $obj = Util\Util::convertToStripeObject($response->json, $opts);
        $obj->setLastResponse($response);

        return $obj;
    }
}
