<?php

// File generated from our OpenAPI spec

namespace S2MemberPro\Stripe\Events;

/**
 * @property \S2MemberPro\Stripe\RelatedObject $related_object Object containing the reference to API resource relevant to the event
 * @property \S2MemberPro\Stripe\EventData\V2CoreAccountIncludingConfigurationRecipientCapabilityStatusUpdatedEventData $data data associated with the event
 */
class V2CoreAccountIncludingConfigurationRecipientCapabilityStatusUpdatedEvent extends \S2MemberPro\Stripe\V2\Core\Event
{
    const LOOKUP_TYPE = 'v2.core.account[configuration.recipient].capability_status_updated';

    /**
     * Retrieves the related object from the API. Make an API request on every call.
     *
     * @return \S2MemberPro\Stripe\V2\Core\Account
     *
     * @throws \S2MemberPro\Stripe\Exception\ApiErrorException if the request fails
     */
    public function fetchRelatedObject()
    {
        $apiMode = \S2MemberPro\Stripe\Util\Util::getApiMode($this->related_object->url);
        list($object, $options) = $this->_request('get', $this->related_object->url, [], [
            'stripe_context' => $this->context,
            'headers' => ['Stripe-Request-Trigger' => 'event=' . $this->id],
        ], [], $apiMode);

        return \S2MemberPro\Stripe\Util\Util::convertToStripeObject($object, $options, $apiMode);
    }

    public static function constructFrom($values, $opts = null, $apiMode = 'v2')
    {
        $evt = parent::constructFrom($values, $opts, $apiMode);
        if (null !== $evt->data) {
            $evt->data = \S2MemberPro\Stripe\EventData\V2CoreAccountIncludingConfigurationRecipientCapabilityStatusUpdatedEventData::constructFrom($evt->data, $opts, $apiMode);
        }

        return $evt;
    }
}
