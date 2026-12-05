<?php

namespace S2MemberPro\Stripe\V2\Core;

/**
 * Base class for V2 events.
 *
 * This is concrete for use in our generated tests. Events returned from the \S2MemberPro\Stripe\V2\Core\EventService
 * will be a subtype of \S2MemberPro\Stripe\V2\Core\Event.
 *
 * @property string $id Unique identifier for the event.
 * @property string $object String representing the object's type. Objects of the same type share the same value of the object field.
 * @property int $created Time at which the object was created.
 * @property \S2MemberPro\Stripe\StripeObject $reason Reason for the event.
 * @property string $type The type of the event.
 * @property null|string $context The Stripe account of the event
 */
class Event extends \S2MemberPro\Stripe\ApiResource
{
    const OBJECT_NAME = 'v2.core.event';
}
