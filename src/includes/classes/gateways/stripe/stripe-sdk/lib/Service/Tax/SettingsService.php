<?php

// File generated from our OpenAPI spec

namespace S2MemberPro\Stripe\Service\Tax;

class SettingsService extends \S2MemberPro\Stripe\Service\AbstractService
{
    public function retrieve($params = null, $opts = null)
    {
        return $this->request('get', '/v1/tax/settings', $params, $opts);
    }

    public function update($params = null, $opts = null)
    {
        return $this->request('post', '/v1/tax/settings', $params, $opts);
    }
}
