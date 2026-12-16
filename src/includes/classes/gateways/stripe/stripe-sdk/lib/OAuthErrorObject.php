<?php

namespace S2MemberPro\Stripe;

class OAuthErrorObject extends StripeObject
{
    public function refreshFrom($values, $opts, $partial = false, $apiMode = 'v1')
    {
        // Unlike most other API resources, the API will omit attributes in
        // error objects when they have a null value. We manually set default
        // values here to facilitate generic error handling.
        $values = \array_merge([
            'error' => null,
            'error_description' => null,
        ], $values);
        parent::refreshFrom($values, $opts, $partial);
    }
}
