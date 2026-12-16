<?php

// File generated from our OpenAPI spec

namespace S2MemberPro\Stripe\Events;

class V2CoreAccountIncludingConfigurationRecipientCapabilityStatusUpdatedEventNotification extends \S2MemberPro\Stripe\V2\Core\EventNotification
{
    const LOOKUP_TYPE = 'v2.core.account[configuration.recipient].capability_status_updated';
    public $related_object;

    public function fetchEvent()
    {
        return parent::fetchEvent();
    }

    public function fetchRelatedObject()
    {
        return parent::fetchRelatedObject();
    }
}
