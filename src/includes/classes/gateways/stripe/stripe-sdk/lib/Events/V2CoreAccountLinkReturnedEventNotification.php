<?php

// File generated from our OpenAPI spec

namespace S2MemberPro\Stripe\Events;

class V2CoreAccountLinkReturnedEventNotification extends \S2MemberPro\Stripe\V2\Core\EventNotification
{
    const LOOKUP_TYPE = 'v2.core.account_link.returned';

    /**
     * Retrieves the full event object from the API. Make an API request on every call.
     *
     * @return V2CoreAccountLinkReturnedEvent
     *
     * @throws \S2MemberPro\Stripe\Exception\ApiErrorException if the request fails
     */
    public function fetchEvent()
    {
        return parent::fetchEvent();
    }
}
