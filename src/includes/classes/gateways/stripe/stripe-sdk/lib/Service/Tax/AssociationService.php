<?php

// File generated from our OpenAPI spec

namespace S2MemberPro\Stripe\Service\Tax;

class AssociationService extends \S2MemberPro\Stripe\Service\AbstractService
{
    public function find($params = null, $opts = null)
    {
        return $this->request('get', '/v1/tax/associations/find', $params, $opts);
    }
}
