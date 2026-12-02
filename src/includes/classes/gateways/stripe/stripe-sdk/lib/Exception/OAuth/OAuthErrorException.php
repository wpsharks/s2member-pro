<?php
// @codingStandardsIgnoreFile

namespace S2MemberProVendor\Stripe\Exception\OAuth;

/**
 * Implements properties and methods common to all (non-SPL) Stripe OAuth
 * exceptions.
 */
abstract class OAuthErrorException extends \S2MemberProVendor\Stripe\Exception\ApiErrorException
{
    protected function constructErrorObject()
    {
        if (is_null($this->jsonBody)) {
            return null;
        }

        return \S2MemberProVendor\Stripe\OAuthErrorObject::constructFrom($this->jsonBody);
    }
}
