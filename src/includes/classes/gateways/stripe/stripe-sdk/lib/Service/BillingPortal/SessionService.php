<?php

// File generated from our OpenAPI spec

namespace S2MemberPro\Stripe\Service\BillingPortal;

class SessionService extends \S2MemberPro\Stripe\Service\AbstractService
{
    public function create($params = null, $opts = null)
    {
        return $this->request('post', '/v1/billing_portal/sessions', $params, $opts);
    }
}
