<?php

namespace S2MemberPro\Stripe\Util;

class EventNotificationTypes
{
    const v2EventMapping = [
        // The beginning of the section generated from our OpenAPI spec
        \S2MemberPro\Stripe\Events\V1BillingMeterErrorReportTriggeredEventNotification::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V1BillingMeterErrorReportTriggeredEventNotification::class,
        \S2MemberPro\Stripe\Events\V1BillingMeterNoMeterFoundEventNotification::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V1BillingMeterNoMeterFoundEventNotification::class,
        \S2MemberPro\Stripe\Events\V2CoreAccountClosedEventNotification::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V2CoreAccountClosedEventNotification::class,
        \S2MemberPro\Stripe\Events\V2CoreAccountCreatedEventNotification::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V2CoreAccountCreatedEventNotification::class,
        \S2MemberPro\Stripe\Events\V2CoreAccountUpdatedEventNotification::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V2CoreAccountUpdatedEventNotification::class,
        \S2MemberPro\Stripe\Events\V2CoreAccountIncludingConfigurationCustomerCapabilityStatusUpdatedEventNotification::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingConfigurationCustomerCapabilityStatusUpdatedEventNotification::class,
        \S2MemberPro\Stripe\Events\V2CoreAccountIncludingConfigurationCustomerUpdatedEventNotification::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingConfigurationCustomerUpdatedEventNotification::class,
        \S2MemberPro\Stripe\Events\V2CoreAccountIncludingConfigurationMerchantCapabilityStatusUpdatedEventNotification::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingConfigurationMerchantCapabilityStatusUpdatedEventNotification::class,
        \S2MemberPro\Stripe\Events\V2CoreAccountIncludingConfigurationMerchantUpdatedEventNotification::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingConfigurationMerchantUpdatedEventNotification::class,
        \S2MemberPro\Stripe\Events\V2CoreAccountIncludingConfigurationRecipientCapabilityStatusUpdatedEventNotification::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingConfigurationRecipientCapabilityStatusUpdatedEventNotification::class,
        \S2MemberPro\Stripe\Events\V2CoreAccountIncludingConfigurationRecipientUpdatedEventNotification::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingConfigurationRecipientUpdatedEventNotification::class,
        \S2MemberPro\Stripe\Events\V2CoreAccountIncludingDefaultsUpdatedEventNotification::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingDefaultsUpdatedEventNotification::class,
        \S2MemberPro\Stripe\Events\V2CoreAccountIncludingFutureRequirementsUpdatedEventNotification::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingFutureRequirementsUpdatedEventNotification::class,
        \S2MemberPro\Stripe\Events\V2CoreAccountIncludingIdentityUpdatedEventNotification::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingIdentityUpdatedEventNotification::class,
        \S2MemberPro\Stripe\Events\V2CoreAccountIncludingRequirementsUpdatedEventNotification::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingRequirementsUpdatedEventNotification::class,
        \S2MemberPro\Stripe\Events\V2CoreAccountLinkReturnedEventNotification::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V2CoreAccountLinkReturnedEventNotification::class,
        \S2MemberPro\Stripe\Events\V2CoreAccountPersonCreatedEventNotification::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V2CoreAccountPersonCreatedEventNotification::class,
        \S2MemberPro\Stripe\Events\V2CoreAccountPersonDeletedEventNotification::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V2CoreAccountPersonDeletedEventNotification::class,
        \S2MemberPro\Stripe\Events\V2CoreAccountPersonUpdatedEventNotification::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V2CoreAccountPersonUpdatedEventNotification::class,
        \S2MemberPro\Stripe\Events\V2CoreEventDestinationPingEventNotification::LOOKUP_TYPE => \S2MemberPro\Stripe\Events\V2CoreEventDestinationPingEventNotification::class,
        // The end of the section generated from our OpenAPI spec
    ];
}
