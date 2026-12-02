<?php
// @codingStandardsIgnoreFile

namespace S2MemberProVendor\Stripe\Reporting;

/**
 * Class ReportType
 *
 * @property string $id
 * @property string $object
 * @property int $data_available_end
 * @property int $data_available_start
 * @property string $name
 * @property int $updated
 * @property string $version
 *
 * @package S2MemberProVendor\Stripe\Reporting
 */
class ReportType extends \S2MemberProVendor\Stripe\ApiResource
{
    const OBJECT_NAME = "reporting.report_type";

    use \S2MemberProVendor\Stripe\ApiOperations\All;
    use \S2MemberProVendor\Stripe\ApiOperations\Retrieve;
}
