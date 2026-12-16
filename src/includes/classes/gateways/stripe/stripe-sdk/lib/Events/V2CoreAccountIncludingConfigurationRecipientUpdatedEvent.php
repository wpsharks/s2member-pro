<?php

// File generated from our OpenAPI spec

namespace S2MemberPro\Stripe\Events;

class V2CoreAccountIncludingConfigurationRecipientUpdatedEvent extends \S2MemberPro\Stripe\V2\Core\Event
{
    const LOOKUP_TYPE = 'v2.core.account[configuration.recipient].updated';

    public function fetchRelatedObject()
    {
        $apiMode = \S2MemberPro\Stripe\Util\Util::getApiMode($this->related_object->url);
        list($object, $options) = $this->_request('get', $this->related_object->url, [], [
            'stripe_context' => $this->context,
            'headers' => ['Stripe-Request-Trigger' => 'event=' . $this->id],
        ], [], $apiMode);

        return \S2MemberPro\Stripe\Util\Util::convertToStripeObject($object, $options, $apiMode);
    }
}
