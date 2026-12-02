<?php
// @codingStandardsIgnoreFile

namespace S2MemberProVendor\Stripe\Terminal;

/**
 * Class ConnectionToken
 *
 * @property string $secret
 *
 * @package S2MemberProVendor\Stripe\Terminal
 */
class ConnectionToken extends \S2MemberProVendor\Stripe\ApiResource
{
    const OBJECT_NAME = "terminal.connection_token";

    use \S2MemberProVendor\Stripe\ApiOperations\Create;
}
