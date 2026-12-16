<?php

namespace S2MemberPro\Stripe\Util;

class EventNotificationTypes
{
    //261215.1914 Use the resolved upstream key strings so evaluating this map does not autoload every resource class.
    const v2EventMapping = [
        // The beginning of the section generated from our OpenAPI spec
        'v1.billing.meter.error_report_triggered' => \S2MemberPro\Stripe\Events\V1BillingMeterErrorReportTriggeredEventNotification::class,
        'v1.billing.meter.no_meter_found' => \S2MemberPro\Stripe\Events\V1BillingMeterNoMeterFoundEventNotification::class,
        'v2.core.account.closed' => \S2MemberPro\Stripe\Events\V2CoreAccountClosedEventNotification::class,
        'v2.core.account.created' => \S2MemberPro\Stripe\Events\V2CoreAccountCreatedEventNotification::class,
        'v2.core.account.updated' => \S2MemberPro\Stripe\Events\V2CoreAccountUpdatedEventNotification::class,
        'v2.core.account[configuration.customer].capability_status_updated' => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingConfigurationCustomerCapabilityStatusUpdatedEventNotification::class,
        'v2.core.account[configuration.customer].updated' => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingConfigurationCustomerUpdatedEventNotification::class,
        'v2.core.account[configuration.merchant].capability_status_updated' => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingConfigurationMerchantCapabilityStatusUpdatedEventNotification::class,
        'v2.core.account[configuration.merchant].updated' => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingConfigurationMerchantUpdatedEventNotification::class,
        'v2.core.account[configuration.recipient].capability_status_updated' => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingConfigurationRecipientCapabilityStatusUpdatedEventNotification::class,
        'v2.core.account[configuration.recipient].updated' => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingConfigurationRecipientUpdatedEventNotification::class,
        'v2.core.account[defaults].updated' => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingDefaultsUpdatedEventNotification::class,
        'v2.core.account[future_requirements].updated' => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingFutureRequirementsUpdatedEventNotification::class,
        'v2.core.account[identity].updated' => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingIdentityUpdatedEventNotification::class,
        'v2.core.account[requirements].updated' => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingRequirementsUpdatedEventNotification::class,
        'v2.core.account_link.returned' => \S2MemberPro\Stripe\Events\V2CoreAccountLinkReturnedEventNotification::class,
        'v2.core.account_person.created' => \S2MemberPro\Stripe\Events\V2CoreAccountPersonCreatedEventNotification::class,
        'v2.core.account_person.deleted' => \S2MemberPro\Stripe\Events\V2CoreAccountPersonDeletedEventNotification::class,
        'v2.core.account_person.updated' => \S2MemberPro\Stripe\Events\V2CoreAccountPersonUpdatedEventNotification::class,
        'v2.core.event_destination.ping' => \S2MemberPro\Stripe\Events\V2CoreEventDestinationPingEventNotification::class,
        // The end of the section generated from our OpenAPI spec
    ];
}
