<?php

// File generated from our OpenAPI spec

namespace S2MemberPro\Stripe\Reserve;

class Plan extends \S2MemberPro\Stripe\ApiResource
{
    const OBJECT_NAME = 'reserve.plan';

    const CREATED_BY_APPLICATION = 'application';
    const CREATED_BY_STRIPE = 'stripe';

    const STATUS_ACTIVE = 'active';
    const STATUS_DISABLED = 'disabled';
    const STATUS_EXPIRED = 'expired';

    const TYPE_FIXED_RELEASE = 'fixed_release';
    const TYPE_ROLLING_RELEASE = 'rolling_release';
}
