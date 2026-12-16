<?php

// File generated from our OpenAPI spec

namespace S2MemberPro\Stripe\BillingPortal;

class Session extends \S2MemberPro\Stripe\ApiResource
{
    const OBJECT_NAME = 'billing_portal.session';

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
