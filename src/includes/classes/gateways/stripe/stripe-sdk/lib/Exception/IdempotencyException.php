<?php
// @codingStandardsIgnoreFile

namespace S2MemberProVendor\Stripe\Exception;

/**
 * IdempotencyException is thrown in cases where an idempotency key was used
 * improperly.
 *
 * @package S2MemberProVendor\Stripe\Exception
 */
class IdempotencyException extends ApiErrorException
{
}
