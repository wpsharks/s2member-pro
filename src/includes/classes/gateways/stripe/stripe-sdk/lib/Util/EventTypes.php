<?php

namespace S2MemberPro\Stripe\Util;

class EventTypes
{
    const v2EventMapping = [
        // The beginning of the section generated from our OpenAPI spec
        \S2MemberPro\Stripe\Events\V1BillingMeterErrorReportTriggeredEvent::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V1BillingMeterErrorReportTriggeredEvent::class,
        \S2MemberPro\Stripe\Events\V1BillingMeterNoMeterFoundEvent::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V1BillingMeterNoMeterFoundEvent::class,
        \S2MemberPro\Stripe\Events\V2CoreAccountClosedEvent::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V2CoreAccountClosedEvent::class,
        \S2MemberPro\Stripe\Events\V2CoreAccountCreatedEvent::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V2CoreAccountCreatedEvent::class,
        \S2MemberPro\Stripe\Events\V2CoreAccountUpdatedEvent::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V2CoreAccountUpdatedEvent::class,
        \S2MemberPro\Stripe\Events\V2CoreAccountIncludingConfigurationCustomerCapabilityStatusUpdatedEvent::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingConfigurationCustomerCapabilityStatusUpdatedEvent::class,
        \S2MemberPro\Stripe\Events\V2CoreAccountIncludingConfigurationCustomerUpdatedEvent::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingConfigurationCustomerUpdatedEvent::class,
        \S2MemberPro\Stripe\Events\V2CoreAccountIncludingConfigurationMerchantCapabilityStatusUpdatedEvent::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingConfigurationMerchantCapabilityStatusUpdatedEvent::class,
        \S2MemberPro\Stripe\Events\V2CoreAccountIncludingConfigurationMerchantUpdatedEvent::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingConfigurationMerchantUpdatedEvent::class,
        \S2MemberPro\Stripe\Events\V2CoreAccountIncludingConfigurationRecipientCapabilityStatusUpdatedEvent::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingConfigurationRecipientCapabilityStatusUpdatedEvent::class,
        \S2MemberPro\Stripe\Events\V2CoreAccountIncludingConfigurationRecipientUpdatedEvent::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingConfigurationRecipientUpdatedEvent::class,
        \S2MemberPro\Stripe\Events\V2CoreAccountIncludingDefaultsUpdatedEvent::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingDefaultsUpdatedEvent::class,
        \S2MemberPro\Stripe\Events\V2CoreAccountIncludingFutureRequirementsUpdatedEvent::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingFutureRequirementsUpdatedEvent::class,
        \S2MemberPro\Stripe\Events\V2CoreAccountIncludingIdentityUpdatedEvent::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingIdentityUpdatedEvent::class,
        \S2MemberPro\Stripe\Events\V2CoreAccountIncludingRequirementsUpdatedEvent::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingRequirementsUpdatedEvent::class,
        \S2MemberPro\Stripe\Events\V2CoreAccountLinkReturnedEvent::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V2CoreAccountLinkReturnedEvent::class,
        \S2MemberPro\Stripe\Events\V2CoreAccountPersonCreatedEvent::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V2CoreAccountPersonCreatedEvent::class,
        \S2MemberPro\Stripe\Events\V2CoreAccountPersonDeletedEvent::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V2CoreAccountPersonDeletedEvent::class,
        \S2MemberPro\Stripe\Events\V2CoreAccountPersonUpdatedEvent::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V2CoreAccountPersonUpdatedEvent::class,
        \S2MemberPro\Stripe\Events\V2CoreEventDestinationPingEvent::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V2CoreEventDestinationPingEvent::class,
        // The end of the section generated from our OpenAPI spec
    ];
}
