<?php

// File generated from our OpenAPI spec

namespace S2MemberPro\Stripe\Service;

class MandateService extends AbstractService
{
    public function retrieve($id, $params = null, $opts = null)
    {
        return $this->request('get', $this->buildPath('/v1/mandates/%s', $id), $params, $opts);
    }
}
