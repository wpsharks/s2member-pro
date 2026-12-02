<?php
// @codingStandardsIgnoreFile

namespace S2MemberProVendor\Stripe\Radar;

/**
 * Class ValueList
 *
 * @property string $id
 * @property string $object
 * @property string $alias
 * @property int $created
 * @property string $created_by
 * @property string $item_type
 * @property Collection $list_items
 * @property bool $livemode
 * @property StripeObject $metadata
 * @property mixed $name
 * @property int $updated
 * @property string $updated_by
 *
 * @package S2MemberProVendor\Stripe\Radar
 */
class ValueList extends \S2MemberProVendor\Stripe\ApiResource
{
    const OBJECT_NAME = "radar.value_list";

    use \S2MemberProVendor\Stripe\ApiOperations\All;
    use \S2MemberProVendor\Stripe\ApiOperations\Create;
    use \S2MemberProVendor\Stripe\ApiOperations\Delete;
    use \S2MemberProVendor\Stripe\ApiOperations\Retrieve;
    use \S2MemberProVendor\Stripe\ApiOperations\Update;
}
