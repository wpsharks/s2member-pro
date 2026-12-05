<?php

// File generated from our OpenAPI spec

namespace S2MemberPro\Stripe\Service;

/**
 * @phpstan-import-type RequestOptionsArray from \S2MemberPro\Stripe\Util\RequestOptions
 *
 * @psalm-import-type RequestOptionsArray from \S2MemberPro\Stripe\Util\RequestOptions
 */
class BalanceSettingsService extends AbstractService
{
    /**
     * Retrieves balance settings for a given connected account.  Related guide: <a
     * href="/connect/authentication">Making API calls for connected accounts</a>.
     *
     * @param null|array{expand?: string[]} $params
     * @param null|RequestOptionsArray|\S2MemberPro\Stripe\Util\RequestOptions $opts
     *
     * @return \S2MemberPro\Stripe\BalanceSettings
     *
     * @throws \S2MemberPro\Stripe\Exception\ApiErrorException if the request fails
     */
    public function retrieve($params = null, $opts = null)
    {
        return $this->request('get', '/v1/balance_settings', $params, $opts);
    }

    /**
     * Updates balance settings for a given connected account.  Related guide: <a
     * href="/connect/authentication">Making API calls for connected accounts</a>.
     *
     * @param null|array{expand?: string[], payments?: array{debit_negative_balances?: bool, payouts?: array{minimum_balance_by_currency?: null|array<string, null|int>, schedule?: array{interval?: string, monthly_payout_days?: int[], weekly_payout_days?: string[]}, statement_descriptor?: string}, settlement_timing?: array{delay_days_override?: null|int}}} $params
     * @param null|RequestOptionsArray|\S2MemberPro\Stripe\Util\RequestOptions $opts
     *
     * @return \S2MemberPro\Stripe\BalanceSettings
     *
     * @throws \S2MemberPro\Stripe\Exception\ApiErrorException if the request fails
     */
    public function update($params = null, $opts = null)
    {
        return $this->request('post', '/v1/balance_settings', $params, $opts);
    }
}
