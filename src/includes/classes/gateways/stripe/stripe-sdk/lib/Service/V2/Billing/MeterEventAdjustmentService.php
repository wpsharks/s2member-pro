<?php

// File generated from our OpenAPI spec

namespace S2MemberPro\Stripe\Service\V2\Billing;

class MeterEventAdjustmentService extends \S2MemberPro\Stripe\Service\AbstractService
{
    public function create($params = null, $opts = null)
    {
        return $this->request('post', '/v2/billing/meter_event_adjustments', $params, $opts);
    }
}
