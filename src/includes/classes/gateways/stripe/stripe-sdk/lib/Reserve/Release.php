<?php

// File generated from our OpenAPI spec

namespace S2MemberPro\Stripe\Reserve;

class Release extends \S2MemberPro\Stripe\ApiResource
{
    const OBJECT_NAME = 'reserve.release';

    const CREATED_BY_APPLICATION = 'application';
    const CREATED_BY_STRIPE = 'stripe';

    const REASON_BULK_HOLD_EXPIRY = 'bulk_hold_expiry';
    const REASON_HOLD_RELEASED_EARLY = 'hold_released_early';
    const REASON_HOLD_REVERSED = 'hold_reversed';
    const REASON_PLAN_DISABLED = 'plan_disabled';
}
