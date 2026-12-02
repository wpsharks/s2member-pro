<?php
// @codingStandardsIgnoreFile

namespace S2MemberProVendor\Stripe\Exception;

/**
 * ApiConnection is thrown in the event that the SDK can't connect to Stripe's
 * servers. That can be for a variety of different reasons from a downed
 * network to a bad TLS certificate.
 *
 * @package S2MemberProVendor\Stripe\Exception
 */
class ApiConnectionException extends ApiErrorException
{
}
