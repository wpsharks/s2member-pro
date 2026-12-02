<?php
// @codingStandardsIgnoreFile

namespace S2MemberProVendor\Stripe\Terminal;

/**
 * Class Location
 *
 * @property string $id
 * @property string $object
 * @property mixed $address
 * @property bool $deleted
 * @property string $display_name
 *
 * @package S2MemberProVendor\Stripe\Terminal
 */
class Location extends \S2MemberProVendor\Stripe\ApiResource
{
    const OBJECT_NAME = "terminal.location";

    use \S2MemberProVendor\Stripe\ApiOperations\All;
    use \S2MemberProVendor\Stripe\ApiOperations\Create;
    use \S2MemberProVendor\Stripe\ApiOperations\Delete;
    use \S2MemberProVendor\Stripe\ApiOperations\Retrieve;
    use \S2MemberProVendor\Stripe\ApiOperations\Update;
}
