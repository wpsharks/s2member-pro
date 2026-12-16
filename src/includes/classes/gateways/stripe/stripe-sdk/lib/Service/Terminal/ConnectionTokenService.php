<?php

// File generated from our OpenAPI spec

namespace S2MemberPro\Stripe\Service\Terminal;

class ConnectionTokenService extends \S2MemberPro\Stripe\Service\AbstractService
{
    public function create($params = null, $opts = null)
    {
        return $this->request('post', '/v1/terminal/connection_tokens', $params, $opts);
    }
}
