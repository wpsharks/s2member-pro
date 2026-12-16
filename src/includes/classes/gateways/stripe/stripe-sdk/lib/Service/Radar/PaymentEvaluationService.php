<?php

// File generated from our OpenAPI spec

namespace S2MemberPro\Stripe\Service\Radar;

class PaymentEvaluationService extends \S2MemberPro\Stripe\Service\AbstractService
{
    public function create($params = null, $opts = null)
    {
        return $this->request('post', '/v1/radar/payment_evaluations', $params, $opts);
    }
}
