<?php

// File generated from our OpenAPI spec

namespace S2MemberPro\Stripe\Service\TestHelpers\Treasury;

class ReceivedCreditService extends \S2MemberPro\Stripe\Service\AbstractService
{
    public function create($params = null, $opts = null)
    {
        return $this->request('post', '/v1/test_helpers/treasury/received_credits', $params, $opts);
    }
}
