<?php
// @codingStandardsIgnoreFile

namespace S2MemberProVendor\Stripe\Issuing;

/**
 * Class Cardholder
 *
 * @property string $id
 * @property string $object
 * @property mixed $billing
 * @property int $created
 * @property string $email
 * @property bool $livemode
 * @property \S2MemberProVendor\Stripe\StripeObject $metadata
 * @property string $name
 * @property string $phone_number
 * @property string $status
 * @property string $type
 *
 * @package S2MemberProVendor\Stripe\Issuing
 */
class Cardholder extends \S2MemberProVendor\Stripe\ApiResource
{
    const OBJECT_NAME = "issuing.cardholder";

    use \S2MemberProVendor\Stripe\ApiOperations\All;
    use \S2MemberProVendor\Stripe\ApiOperations\Create;
    use \S2MemberProVendor\Stripe\ApiOperations\Retrieve;
    use \S2MemberProVendor\Stripe\ApiOperations\Update;
}
