<?php
// @codingStandardsIgnoreFile

namespace S2MemberProVendor\Stripe\Radar;

/**
 * Class ValueListItem
 *
 * @property string $id
 * @property string $object
 * @property int $created
 * @property string $created_by
 * @property string $list
 * @property bool $livemode
 * @property string $value
 *
 * @package S2MemberProVendor\Stripe\Radar
 */
class ValueListItem extends \S2MemberProVendor\Stripe\ApiResource
{
    const OBJECT_NAME = "radar.value_list_item";

    use \S2MemberProVendor\Stripe\ApiOperations\All;
    use \S2MemberProVendor\Stripe\ApiOperations\Create;
    use \S2MemberProVendor\Stripe\ApiOperations\Delete;
    use \S2MemberProVendor\Stripe\ApiOperations\Retrieve;
}
