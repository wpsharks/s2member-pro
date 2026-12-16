<?php

// File generated from our OpenAPI spec

namespace S2MemberPro\Stripe\Service\Billing;

class CreditBalanceSummaryService extends \S2MemberPro\Stripe\Service\AbstractService
{
    public function retrieve($params = null, $opts = null)
    {
        return $this->request('get', '/v1/billing/credit_balance_summary', $params, $opts);
    }
}
