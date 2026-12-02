<?php
// @codingStandardsIgnoreFile

namespace S2MemberProVendor\Stripe\Issuing;

/**
 * Class Transaction
 *
 * @property string $id
 * @property string $object
 * @property int $amount
 * @property string $authorization
 * @property string $balance_transaction
 * @property string $card
 * @property string $cardholder
 * @property int $created
 * @property string $currency
 * @property string $dispute
 * @property bool $livemode
 * @property mixed $merchant_data
 * @property int $merchant_amount
 * @property string $merchant_currency
 * @property \S2MemberProVendor\Stripe\StripeObject $metadata
 * @property string $type
 *
 * @package S2MemberProVendor\Stripe\Issuing
 */
class Transaction extends \S2MemberProVendor\Stripe\ApiResource
{
    const OBJECT_NAME = "issuing.transaction";

    use \S2MemberProVendor\Stripe\ApiOperations\All;
    use \S2MemberProVendor\Stripe\ApiOperations\Create;
    use \S2MemberProVendor\Stripe\ApiOperations\Retrieve;
    use \S2MemberProVendor\Stripe\ApiOperations\Update;
}
