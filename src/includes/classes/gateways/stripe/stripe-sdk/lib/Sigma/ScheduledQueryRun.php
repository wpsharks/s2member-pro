<?php
// @codingStandardsIgnoreFile

namespace S2MemberProVendor\Stripe\Sigma;

/**
 * Class Authorization
 *
 * @property string $id
 * @property string $object
 * @property int $created
 * @property int $data_load_time
 * @property string $error
 * @property \S2MemberProVendor\Stripe\File $file
 * @property bool $livemode
 * @property int $result_available_until
 * @property string $sql
 * @property string $status
 * @property string $title
 *
 * @package S2MemberProVendor\Stripe\Sigma
 */
class ScheduledQueryRun extends \S2MemberProVendor\Stripe\ApiResource
{
    const OBJECT_NAME = "scheduled_query_run";

    use \S2MemberProVendor\Stripe\ApiOperations\All;
    use \S2MemberProVendor\Stripe\ApiOperations\Retrieve;

    public static function classUrl()
    {
        return "/v1/sigma/scheduled_query_runs";
    }
}
