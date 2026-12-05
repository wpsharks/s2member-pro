<?php

// File generated from our OpenAPI spec

namespace S2MemberPro\Stripe\Service\Issuing;

/**
 * @phpstan-import-type RequestOptionsArray from \S2MemberPro\Stripe\Util\RequestOptions
 *
 * @psalm-import-type RequestOptionsArray from \S2MemberPro\Stripe\Util\RequestOptions
 */
class AuthorizationService extends \S2MemberPro\Stripe\Service\AbstractService
{
    /**
     * Returns a list of Issuing <code>Authorization</code> objects. The objects are
     * sorted in descending order by creation date, with the most recently created
     * object appearing first.
     *
     * @param null|array{card?: string, cardholder?: string, created?: array|int, ending_before?: string, expand?: string[], limit?: int, starting_after?: string, status?: string} $params
     * @param null|RequestOptionsArray|\S2MemberPro\Stripe\Util\RequestOptions $opts
     *
     * @return \S2MemberPro\Stripe\Collection<\S2MemberPro\Stripe\Issuing\Authorization>
     *
     * @throws \S2MemberPro\Stripe\Exception\ApiErrorException if the request fails
     */
    public function all($params = null, $opts = null)
    {
        return $this->requestCollection('get', '/v1/issuing/authorizations', $params, $opts);
    }

    /**
     * [Deprecated] Approves a pending Issuing <code>Authorization</code> object. This
     * request should be made within the timeout window of the <a
     * href="/docs/issuing/controls/real-time-authorizations">real-time
     * authorization</a> flow.  This method is deprecated. Instead, <a
     * href="/docs/issuing/controls/real-time-authorizations#authorization-handling">respond
     * directly to the webhook request to approve an authorization</a>.
     *
     * @deprecated  this method is deprecated, please refer to the description for details
     *
     * @param string $id
     * @param null|array{amount?: int, expand?: string[], metadata?: null|array<string, string>} $params
     * @param null|RequestOptionsArray|\S2MemberPro\Stripe\Util\RequestOptions $opts
     *
     * @return \S2MemberPro\Stripe\Issuing\Authorization
     *
     * @throws \S2MemberPro\Stripe\Exception\ApiErrorException if the request fails
     */
    public function approve($id, $params = null, $opts = null)
    {
        return $this->request('post', $this->buildPath('/v1/issuing/authorizations/%s/approve', $id), $params, $opts);
    }

    /**
     * [Deprecated] Declines a pending Issuing <code>Authorization</code> object. This
     * request should be made within the timeout window of the <a
     * href="/docs/issuing/controls/real-time-authorizations">real time
     * authorization</a> flow. This method is deprecated. Instead, <a
     * href="/docs/issuing/controls/real-time-authorizations#authorization-handling">respond
     * directly to the webhook request to decline an authorization</a>.
     *
     * @deprecated  this method is deprecated, please refer to the description for details
     *
     * @param string $id
     * @param null|array{expand?: string[], metadata?: null|array<string, string>} $params
     * @param null|RequestOptionsArray|\S2MemberPro\Stripe\Util\RequestOptions $opts
     *
     * @return \S2MemberPro\Stripe\Issuing\Authorization
     *
     * @throws \S2MemberPro\Stripe\Exception\ApiErrorException if the request fails
     */
    public function decline($id, $params = null, $opts = null)
    {
        return $this->request('post', $this->buildPath('/v1/issuing/authorizations/%s/decline', $id), $params, $opts);
    }

    /**
     * Retrieves an Issuing <code>Authorization</code> object.
     *
     * @param string $id
     * @param null|array{expand?: string[]} $params
     * @param null|RequestOptionsArray|\S2MemberPro\Stripe\Util\RequestOptions $opts
     *
     * @return \S2MemberPro\Stripe\Issuing\Authorization
     *
     * @throws \S2MemberPro\Stripe\Exception\ApiErrorException if the request fails
     */
    public function retrieve($id, $params = null, $opts = null)
    {
        return $this->request('get', $this->buildPath('/v1/issuing/authorizations/%s', $id), $params, $opts);
    }

    /**
     * Updates the specified Issuing <code>Authorization</code> object by setting the
     * values of the parameters passed. Any parameters not provided will be left
     * unchanged.
     *
     * @param string $id
     * @param null|array{expand?: string[], metadata?: null|array<string, string>} $params
     * @param null|RequestOptionsArray|\S2MemberPro\Stripe\Util\RequestOptions $opts
     *
     * @return \S2MemberPro\Stripe\Issuing\Authorization
     *
     * @throws \S2MemberPro\Stripe\Exception\ApiErrorException if the request fails
     */
    public function update($id, $params = null, $opts = null)
    {
        return $this->request('post', $this->buildPath('/v1/issuing/authorizations/%s', $id), $params, $opts);
    }
}
