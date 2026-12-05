<?php

namespace S2MemberPro\Stripe\Exception\OAuth;

/**
 * Implements properties and methods common to all (non-SPL) Stripe OAuth
 * exceptions.
 */
abstract class OAuthErrorException extends \S2MemberPro\Stripe\Exception\ApiErrorException
{
    protected function constructErrorObject()
    {
        if (null === $this->jsonBody) {
            return null;
        }

        return \S2MemberPro\Stripe\OAuthErrorObject::constructFrom($this->jsonBody);
    }
}
