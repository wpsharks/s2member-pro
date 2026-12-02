<?php
// @codingStandardsIgnoreFile

namespace S2MemberProVendor\Stripe\Util;

use S2MemberProVendor\Stripe\StripeObject;

abstract class Util
{
    private static $isMbstringAvailable = null;
    private static $isHashEqualsAvailable = null;

    /**
     * Whether the provided array (or other) is a list rather than a dictionary.
     * A list is defined as an array for which all the keys are consecutive
     * integers starting at 0. Empty arrays are considered to be lists.
     *
     * @param array|mixed $array
     * @return boolean true if the given object is a list.
     */
    public static function isList($array)
    {
        if (!is_array($array)) {
            return false;
        }
        if ($array === []) {
            return true;
        }
        if (array_keys($array) !== range(0, count($array) - 1)) {
            return false;
        }
        return true;
    }

    /**
     * Converts a response from the Stripe API to the corresponding PHP object.
     *
     * @param array $resp The response from the Stripe API.
     * @param array $opts
     * @return StripeObject|array
     */
    public static function convertToStripeObject($resp, $opts)
    {
        $types = [
            // data structures
            \S2MemberProVendor\Stripe\Collection::OBJECT_NAME => \S2MemberProVendor\Stripe\Collection::class,

            // business objects
            \S2MemberProVendor\Stripe\Account::OBJECT_NAME => \S2MemberProVendor\Stripe\Account::class,
            \S2MemberProVendor\Stripe\AccountLink::OBJECT_NAME => \S2MemberProVendor\Stripe\AccountLink::class,
            \S2MemberProVendor\Stripe\AlipayAccount::OBJECT_NAME => \S2MemberProVendor\Stripe\AlipayAccount::class,
            \S2MemberProVendor\Stripe\ApplePayDomain::OBJECT_NAME => \S2MemberProVendor\Stripe\ApplePayDomain::class,
            \S2MemberProVendor\Stripe\ApplicationFee::OBJECT_NAME => \S2MemberProVendor\Stripe\ApplicationFee::class,
            \S2MemberProVendor\Stripe\ApplicationFeeRefund::OBJECT_NAME => \S2MemberProVendor\Stripe\ApplicationFeeRefund::class,
            \S2MemberProVendor\Stripe\Balance::OBJECT_NAME => \S2MemberProVendor\Stripe\Balance::class,
            \S2MemberProVendor\Stripe\BalanceTransaction::OBJECT_NAME => \S2MemberProVendor\Stripe\BalanceTransaction::class,
            \S2MemberProVendor\Stripe\BankAccount::OBJECT_NAME => \S2MemberProVendor\Stripe\BankAccount::class,
            \S2MemberProVendor\Stripe\BitcoinReceiver::OBJECT_NAME => \S2MemberProVendor\Stripe\BitcoinReceiver::class,
            \S2MemberProVendor\Stripe\BitcoinTransaction::OBJECT_NAME => \S2MemberProVendor\Stripe\BitcoinTransaction::class,
            \S2MemberProVendor\Stripe\Capability::OBJECT_NAME => \S2MemberProVendor\Stripe\Capability::class,
            \S2MemberProVendor\Stripe\Card::OBJECT_NAME => \S2MemberProVendor\Stripe\Card::class,
            \S2MemberProVendor\Stripe\Charge::OBJECT_NAME => \S2MemberProVendor\Stripe\Charge::class,
            \S2MemberProVendor\Stripe\Checkout\Session::OBJECT_NAME => \S2MemberProVendor\Stripe\Checkout\Session::class,
            \S2MemberProVendor\Stripe\CountrySpec::OBJECT_NAME => \S2MemberProVendor\Stripe\CountrySpec::class,
            \S2MemberProVendor\Stripe\Coupon::OBJECT_NAME => \S2MemberProVendor\Stripe\Coupon::class,
            \S2MemberProVendor\Stripe\CreditNote::OBJECT_NAME => \S2MemberProVendor\Stripe\CreditNote::class,
            \S2MemberProVendor\Stripe\Customer::OBJECT_NAME => \S2MemberProVendor\Stripe\Customer::class,
            \S2MemberProVendor\Stripe\CustomerBalanceTransaction::OBJECT_NAME => \S2MemberProVendor\Stripe\CustomerBalanceTransaction::class,
            \S2MemberProVendor\Stripe\Discount::OBJECT_NAME => \S2MemberProVendor\Stripe\Discount::class,
            \S2MemberProVendor\Stripe\Dispute::OBJECT_NAME => \S2MemberProVendor\Stripe\Dispute::class,
            \S2MemberProVendor\Stripe\EphemeralKey::OBJECT_NAME => \S2MemberProVendor\Stripe\EphemeralKey::class,
            \S2MemberProVendor\Stripe\Event::OBJECT_NAME => \S2MemberProVendor\Stripe\Event::class,
            \S2MemberProVendor\Stripe\ExchangeRate::OBJECT_NAME => \S2MemberProVendor\Stripe\ExchangeRate::class,
            \S2MemberProVendor\Stripe\File::OBJECT_NAME => \S2MemberProVendor\Stripe\File::class,
            \S2MemberProVendor\Stripe\File::OBJECT_NAME_ALT => \S2MemberProVendor\Stripe\File::class,
            \S2MemberProVendor\Stripe\FileLink::OBJECT_NAME => \S2MemberProVendor\Stripe\FileLink::class,
            \S2MemberProVendor\Stripe\Invoice::OBJECT_NAME => \S2MemberProVendor\Stripe\Invoice::class,
            \S2MemberProVendor\Stripe\InvoiceItem::OBJECT_NAME => \S2MemberProVendor\Stripe\InvoiceItem::class,
            \S2MemberProVendor\Stripe\InvoiceLineItem::OBJECT_NAME => \S2MemberProVendor\Stripe\InvoiceLineItem::class,
            \S2MemberProVendor\Stripe\Issuing\Authorization::OBJECT_NAME => \S2MemberProVendor\Stripe\Issuing\Authorization::class,
            \S2MemberProVendor\Stripe\Issuing\Card::OBJECT_NAME => \S2MemberProVendor\Stripe\Issuing\Card::class,
            \S2MemberProVendor\Stripe\Issuing\CardDetails::OBJECT_NAME => \S2MemberProVendor\Stripe\Issuing\CardDetails::class,
            \S2MemberProVendor\Stripe\Issuing\Cardholder::OBJECT_NAME => \S2MemberProVendor\Stripe\Issuing\Cardholder::class,
            \S2MemberProVendor\Stripe\Issuing\Dispute::OBJECT_NAME => \S2MemberProVendor\Stripe\Issuing\Dispute::class,
            \S2MemberProVendor\Stripe\Issuing\Transaction::OBJECT_NAME => \S2MemberProVendor\Stripe\Issuing\Transaction::class,
            \S2MemberProVendor\Stripe\LoginLink::OBJECT_NAME => \S2MemberProVendor\Stripe\LoginLink::class,
            \S2MemberProVendor\Stripe\Order::OBJECT_NAME => \S2MemberProVendor\Stripe\Order::class,
            \S2MemberProVendor\Stripe\OrderItem::OBJECT_NAME => \S2MemberProVendor\Stripe\OrderItem::class,
            \S2MemberProVendor\Stripe\OrderReturn::OBJECT_NAME => \S2MemberProVendor\Stripe\OrderReturn::class,
            \S2MemberProVendor\Stripe\PaymentIntent::OBJECT_NAME => \S2MemberProVendor\Stripe\PaymentIntent::class,
            \S2MemberProVendor\Stripe\PaymentMethod::OBJECT_NAME => \S2MemberProVendor\Stripe\PaymentMethod::class,
            \S2MemberProVendor\Stripe\Payout::OBJECT_NAME => \S2MemberProVendor\Stripe\Payout::class,
            \S2MemberProVendor\Stripe\Person::OBJECT_NAME => \S2MemberProVendor\Stripe\Person::class,
            \S2MemberProVendor\Stripe\Plan::OBJECT_NAME => \S2MemberProVendor\Stripe\Plan::class,
            \S2MemberProVendor\Stripe\Product::OBJECT_NAME => \S2MemberProVendor\Stripe\Product::class,
            \S2MemberProVendor\Stripe\Radar\EarlyFraudWarning::OBJECT_NAME => \S2MemberProVendor\Stripe\Radar\EarlyFraudWarning::class,
            \S2MemberProVendor\Stripe\Radar\ValueList::OBJECT_NAME => \S2MemberProVendor\Stripe\Radar\ValueList::class,
            \S2MemberProVendor\Stripe\Radar\ValueListItem::OBJECT_NAME => \S2MemberProVendor\Stripe\Radar\ValueListItem::class,
            \S2MemberProVendor\Stripe\Recipient::OBJECT_NAME => \S2MemberProVendor\Stripe\Recipient::class,
            \S2MemberProVendor\Stripe\RecipientTransfer::OBJECT_NAME => \S2MemberProVendor\Stripe\RecipientTransfer::class,
            \S2MemberProVendor\Stripe\Refund::OBJECT_NAME => \S2MemberProVendor\Stripe\Refund::class,
            \S2MemberProVendor\Stripe\Reporting\ReportRun::OBJECT_NAME => \S2MemberProVendor\Stripe\Reporting\ReportRun::class,
            \S2MemberProVendor\Stripe\Reporting\ReportType::OBJECT_NAME => \S2MemberProVendor\Stripe\Reporting\ReportType::class,
            \S2MemberProVendor\Stripe\Review::OBJECT_NAME => \S2MemberProVendor\Stripe\Review::class,
            \S2MemberProVendor\Stripe\SetupIntent::OBJECT_NAME => \S2MemberProVendor\Stripe\SetupIntent::class,
            \S2MemberProVendor\Stripe\Sigma\ScheduledQueryRun::OBJECT_NAME => \S2MemberProVendor\Stripe\Sigma\ScheduledQueryRun::class,
            \S2MemberProVendor\Stripe\SKU::OBJECT_NAME => \S2MemberProVendor\Stripe\SKU::class,
            \S2MemberProVendor\Stripe\Source::OBJECT_NAME => \S2MemberProVendor\Stripe\Source::class,
            \S2MemberProVendor\Stripe\SourceTransaction::OBJECT_NAME => \S2MemberProVendor\Stripe\SourceTransaction::class,
            \S2MemberProVendor\Stripe\Subscription::OBJECT_NAME => \S2MemberProVendor\Stripe\Subscription::class,
            \S2MemberProVendor\Stripe\SubscriptionItem::OBJECT_NAME => \S2MemberProVendor\Stripe\SubscriptionItem::class,
            \S2MemberProVendor\Stripe\SubscriptionSchedule::OBJECT_NAME => \S2MemberProVendor\Stripe\SubscriptionSchedule::class,
            \S2MemberProVendor\Stripe\TaxId::OBJECT_NAME => \S2MemberProVendor\Stripe\TaxId::class,
            \S2MemberProVendor\Stripe\TaxRate::OBJECT_NAME => \S2MemberProVendor\Stripe\TaxRate::class,
            \S2MemberProVendor\Stripe\ThreeDSecure::OBJECT_NAME => \S2MemberProVendor\Stripe\ThreeDSecure::class,
            \S2MemberProVendor\Stripe\Terminal\ConnectionToken::OBJECT_NAME => \S2MemberProVendor\Stripe\Terminal\ConnectionToken::class,
            \S2MemberProVendor\Stripe\Terminal\Location::OBJECT_NAME => \S2MemberProVendor\Stripe\Terminal\Location::class,
            \S2MemberProVendor\Stripe\Terminal\Reader::OBJECT_NAME => \S2MemberProVendor\Stripe\Terminal\Reader::class,
            \S2MemberProVendor\Stripe\Token::OBJECT_NAME => \S2MemberProVendor\Stripe\Token::class,
            \S2MemberProVendor\Stripe\Topup::OBJECT_NAME => \S2MemberProVendor\Stripe\Topup::class,
            \S2MemberProVendor\Stripe\Transfer::OBJECT_NAME => \S2MemberProVendor\Stripe\Transfer::class,
            \S2MemberProVendor\Stripe\TransferReversal::OBJECT_NAME => \S2MemberProVendor\Stripe\TransferReversal::class,
            \S2MemberProVendor\Stripe\UsageRecord::OBJECT_NAME => \S2MemberProVendor\Stripe\UsageRecord::class,
            \S2MemberProVendor\Stripe\UsageRecordSummary::OBJECT_NAME => \S2MemberProVendor\Stripe\UsageRecordSummary::class,
            \S2MemberProVendor\Stripe\WebhookEndpoint::OBJECT_NAME => \S2MemberProVendor\Stripe\WebhookEndpoint::class,
        ];
        if (self::isList($resp)) {
            $mapped = [];
            foreach ($resp as $i) {
                array_push($mapped, self::convertToStripeObject($i, $opts));
            }
            return $mapped;
        } elseif (is_array($resp)) {
            if (isset($resp['object']) && is_string($resp['object']) && isset($types[$resp['object']])) {
                $class = $types[$resp['object']];
            } else {
                $class = \S2MemberProVendor\Stripe\StripeObject::class;
            }
            return $class::constructFrom($resp, $opts);
        } else {
            return $resp;
        }
    }

    /**
     * @param string|mixed $value A string to UTF8-encode.
     *
     * @return string|mixed The UTF8-encoded string, or the object passed in if
     *    it wasn't a string.
     */
    public static function utf8($value)
    {
        if (self::$isMbstringAvailable === null) {
            self::$isMbstringAvailable = function_exists('mb_detect_encoding');

            if (!self::$isMbstringAvailable) {
                trigger_error("It looks like the mbstring extension is not enabled. " .
                    "UTF-8 strings will not properly be encoded. Ask your system " .
                    "administrator to enable the mbstring extension, or write to " .
                    "support@stripe.com if you have any questions.", E_USER_WARNING);
            }
        }

        if (is_string($value) && self::$isMbstringAvailable && mb_detect_encoding($value, "UTF-8", true) != "UTF-8") {
            //260816 utf8_encode() is deprecated on PHP 8.2+; preserve its ISO-8859-1-to-UTF-8 conversion with mbstring.
            return mb_convert_encoding($value, "UTF-8", "ISO-8859-1");
        } else {
            return $value;
        }
    }

    /**
     * Compares two strings for equality. The time taken is independent of the
     * number of characters that match.
     *
     * @param string $a one of the strings to compare.
     * @param string $b the other string to compare.
     * @return bool true if the strings are equal, false otherwise.
     */
    public static function secureCompare($a, $b)
    {
        if (self::$isHashEqualsAvailable === null) {
            self::$isHashEqualsAvailable = function_exists('hash_equals');
        }

        if (self::$isHashEqualsAvailable) {
            return hash_equals($a, $b);
        } else {
            if (strlen($a) != strlen($b)) {
                return false;
            }

            $result = 0;
            for ($i = 0; $i < strlen($a); $i++) {
                $result |= ord($a[$i]) ^ ord($b[$i]);
            }
            return ($result == 0);
        }
    }

    /**
     * Recursively goes through an array of parameters. If a parameter is an instance of
     * ApiResource, then it is replaced by the resource's ID.
     * Also clears out null values.
     *
     * @param mixed $h
     * @return mixed
     */
    public static function objectsToIds($h)
    {
        if ($h instanceof \S2MemberProVendor\Stripe\ApiResource) {
            return $h->id;
        } elseif (static::isList($h)) {
            $results = [];
            foreach ($h as $v) {
                array_push($results, static::objectsToIds($v));
            }
            return $results;
        } elseif (is_array($h)) {
            $results = [];
            foreach ($h as $k => $v) {
                if (is_null($v)) {
                    continue;
                }
                $results[$k] = static::objectsToIds($v);
            }
            return $results;
        } else {
            return $h;
        }
    }

    /**
     * @param array $params
     *
     * @return string
     */
    public static function encodeParameters($params)
    {
        $flattenedParams = self::flattenParams($params);
        $pieces = [];
        foreach ($flattenedParams as $param) {
            list($k, $v) = $param;
            array_push($pieces, self::urlEncode($k) . '=' . self::urlEncode($v));
        }
        return implode('&', $pieces);
    }

    /**
     * @param array $params
     * @param string|null $parentKey
     *
     * @return array
     */
    public static function flattenParams($params, $parentKey = null)
    {
        $result = [];

        foreach ($params as $key => $value) {
            $calculatedKey = $parentKey ? "{$parentKey}[{$key}]" : $key;

            if (self::isList($value)) {
                $result = array_merge($result, self::flattenParamsList($value, $calculatedKey));
            } elseif (is_array($value)) {
                $result = array_merge($result, self::flattenParams($value, $calculatedKey));
            } else {
                array_push($result, [$calculatedKey, $value]);
            }
        }

        return $result;
    }

    /**
     * @param array $value
     * @param string $calculatedKey
     *
     * @return array
     */
    public static function flattenParamsList($value, $calculatedKey)
    {
        $result = [];

        foreach ($value as $i => $elem) {
            if (self::isList($elem)) {
                $result = array_merge($result, self::flattenParamsList($elem, $calculatedKey));
            } elseif (is_array($elem)) {
                $result = array_merge($result, self::flattenParams($elem, "{$calculatedKey}[{$i}]"));
            } else {
                array_push($result, ["{$calculatedKey}[{$i}]", $elem]);
            }
        }

        return $result;
    }

    /**
     * @param string $key A string to URL-encode.
     *
     * @return string The URL-encoded string.
     */
    public static function urlEncode($key)
    {
        $s = urlencode($key);

        // Don't use strict form encoding by changing the square bracket control
        // characters back to their literals. This is fine by the server, and
        // makes these parameter strings easier to read.
        $s = str_replace('%5B', '[', $s);
        $s = str_replace('%5D', ']', $s);

        return $s;
    }

    public static function normalizeId($id)
    {
        if (is_array($id)) {
            $params = $id;
            $id = $params['id'];
            unset($params['id']);
        } else {
            $params = [];
        }
        return [$id, $params];
    }

    /**
     * Returns UNIX timestamp in milliseconds
     *
     * @return integer current time in millis
     */
    public static function currentTimeMillis()
    {
        return (int) round(microtime(true) * 1000);
    }
}
