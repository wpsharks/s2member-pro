<?php
// @codingStandardsIgnoreFile

namespace S2MemberProVendor\Stripe\ApiOperations;

/**
 * Trait for listable resources. Adds a `all()` static method to the class.
 *
 * This trait should only be applied to classes that derive from StripeObject.
 */
trait All
{
    /**
     * @param array|null $params
     * @param array|string|null $opts
     *
     * @throws \S2MemberProVendor\Stripe\Exception\ApiErrorException if the request fails
     *
     * @return \S2MemberProVendor\Stripe\Collection of ApiResources
     */
    public static function all($params = null, $opts = null)
    {
        self::_validateParams($params);
        $url = static::classUrl();

        list($response, $opts) = static::_staticRequest('get', $url, $params, $opts);
        $obj = \S2MemberProVendor\Stripe\Util\Util::convertToStripeObject($response->json, $opts);
        if (!($obj instanceof \S2MemberProVendor\Stripe\Collection)) {
            throw new \S2MemberProVendor\Stripe\Exception\UnexpectedValueException(
                'Expected type ' . \S2MemberProVendor\Stripe\Collection::class . ', got "' . get_class($obj) . '" instead.'
            );
        }
        $obj->setLastResponse($response);
        $obj->setFilters($params);
        return $obj;
    }
}
