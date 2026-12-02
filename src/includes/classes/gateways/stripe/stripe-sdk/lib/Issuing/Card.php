<?php
// @codingStandardsIgnoreFile

namespace S2MemberProVendor\Stripe\Issuing;

/**
 * Class Card
 *
 * @property string $id
 * @property string $object
 * @property mixed $authorization_controls
 * @property mixed $billing
 * @property string $brand
 * @property Cardholder $cardholder
 * @property int $created
 * @property string $currency
 * @property int $exp_month
 * @property int $exp_year
 * @property string $last4
 * @property bool $livemode
 * @property \S2MemberProVendor\Stripe\StripeObject $metadata
 * @property string $name
 * @property mixed $shipping
 * @property string $status
 * @property string $type
 *
 * @package S2MemberProVendor\Stripe\Issuing
 */
class Card extends \S2MemberProVendor\Stripe\ApiResource
{
    const OBJECT_NAME = "issuing.card";

    use \S2MemberProVendor\Stripe\ApiOperations\All;
    use \S2MemberProVendor\Stripe\ApiOperations\Create;
    use \S2MemberProVendor\Stripe\ApiOperations\Retrieve;
    use \S2MemberProVendor\Stripe\ApiOperations\Update;

    /**
     * @param array|null $params
     * @param array|string|null $options
     *
     * @throws \S2MemberProVendor\Stripe\Exception\ApiErrorException if the request fails
     *
     * @return CardDetails The card details associated with that issuing card.
     */
    public function details($params = null, $options = null)
    {
        $url = $this->instanceUrl() . '/details';
        list($response, $opts) = $this->_request('get', $url, $params, $options);
        $obj = \S2MemberProVendor\Stripe\Util\Util::convertToStripeObject($response, $opts);
        $obj->setLastResponse($response);
        return $obj;
    }
}
