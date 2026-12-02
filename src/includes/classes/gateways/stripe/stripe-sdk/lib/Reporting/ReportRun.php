<?php
// @codingStandardsIgnoreFile

namespace S2MemberProVendor\Stripe\Reporting;

/**
 * Class ReportRun
 *
 * @property string $id
 * @property string $object
 * @property int $created
 * @property string $error
 * @property bool $livemode
 * @property mixed $parameters
 * @property string $report_type
 * @property mixed $result
 * @property string $status
 * @property int $succeeded_at
 *
 * @package S2MemberProVendor\Stripe\Reporting
 */
class ReportRun extends \S2MemberProVendor\Stripe\ApiResource
{
    const OBJECT_NAME = "reporting.report_run";

    use \S2MemberProVendor\Stripe\ApiOperations\All;
    use \S2MemberProVendor\Stripe\ApiOperations\Create;
    use \S2MemberProVendor\Stripe\ApiOperations\Retrieve;
}
