<?php

// File generated from our OpenAPI spec

namespace S2MemberPro\Stripe\Service\Billing;

class MeterEventService extends \S2MemberPro\Stripe\Service\AbstractService
{
    public function create($params = null, $opts = null)
    {
        return $this->request('post', '/v1/billing/meter_events', $params, $opts);
    }
}
