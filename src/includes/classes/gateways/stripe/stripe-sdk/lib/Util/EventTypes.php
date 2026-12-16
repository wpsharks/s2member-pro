<?php

namespace S2MemberPro\Stripe\Util;

class EventTypes
{
    //261215.1914 Use the resolved upstream key strings so evaluating this map does not autoload every resource class.
    const v2EventMapping = [
        // The beginning of the section generated from our OpenAPI spec
        'v1.billing.meter.error_report_triggered' => \S2MemberPro\Stripe\Events\V1BillingMeterErrorReportTriggeredEvent::class,
        'v1.billing.meter.no_meter_found' => \S2MemberPro\Stripe\Events\V1BillingMeterNoMeterFoundEvent::class,
        'v2.core.account.closed' => \S2MemberPro\Stripe\Events\V2CoreAccountClosedEvent::class,
        'v2.core.account.created' => \S2MemberPro\Stripe\Events\V2CoreAccountCreatedEvent::class,
        'v2.core.account.updated' => \S2MemberPro\Stripe\Events\V2CoreAccountUpdatedEvent::class,
        'v2.core.account[configuration.customer].capability_status_updated' => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingConfigurationCustomerCapabilityStatusUpdatedEvent::class,
        'v2.core.account[configuration.customer].updated' => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingConfigurationCustomerUpdatedEvent::class,
        'v2.core.account[configuration.merchant].capability_status_updated' => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingConfigurationMerchantCapabilityStatusUpdatedEvent::class,
        'v2.core.account[configuration.merchant].updated' => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingConfigurationMerchantUpdatedEvent::class,
        'v2.core.account[configuration.recipient].capability_status_updated' => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingConfigurationRecipientCapabilityStatusUpdatedEvent::class,
        'v2.core.account[configuration.recipient].updated' => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingConfigurationRecipientUpdatedEvent::class,
        'v2.core.account[defaults].updated' => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingDefaultsUpdatedEvent::class,
        'v2.core.account[future_requirements].updated' => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingFutureRequirementsUpdatedEvent::class,
        'v2.core.account[identity].updated' => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingIdentityUpdatedEvent::class,
        'v2.core.account[requirements].updated' => \S2MemberPro\Stripe\Events\V2CoreAccountIncludingRequirementsUpdatedEvent::class,
        'v2.core.account_link.returned' => \S2MemberPro\Stripe\Events\V2CoreAccountLinkReturnedEvent::class,
        'v2.core.account_person.created' => \S2MemberPro\Stripe\Events\V2CoreAccountPersonCreatedEvent::class,
        'v2.core.account_person.deleted' => \S2MemberPro\Stripe\Events\V2CoreAccountPersonDeletedEvent::class,
        'v2.core.account_person.updated' => \S2MemberPro\Stripe\Events\V2CoreAccountPersonUpdatedEvent::class,
        'v2.core.event_destination.ping' => \S2MemberPro\Stripe\Events\V2CoreEventDestinationPingEvent::class,
        // The end of the section generated from our OpenAPI spec
    ];
}
