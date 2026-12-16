<?php

namespace S2MemberPro\Stripe\Events;

use S2MemberPro\Stripe\V2\Core\EventNotification;

class UnknownEventNotification extends EventNotification
{
    public $related_object;

    public function fetchRelatedObject()
    {
        return parent::fetchRelatedObject();
    }
}
