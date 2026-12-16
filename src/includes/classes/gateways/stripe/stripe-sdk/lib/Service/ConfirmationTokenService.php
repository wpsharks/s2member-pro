<?php

// File generated from our OpenAPI spec

namespace S2MemberPro\Stripe\Service;

class ConfirmationTokenService extends AbstractService
{
    public function retrieve($id, $params = null, $opts = null)
    {
        return $this->request('get', $this->buildPath('/v1/confirmation_tokens/%s', $id), $params, $opts);
    }
}
