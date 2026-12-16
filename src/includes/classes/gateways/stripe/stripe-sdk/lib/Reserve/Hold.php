<?php

// File generated from our OpenAPI spec

namespace S2MemberPro\Stripe\Reserve;

class Hold extends \S2MemberPro\Stripe\ApiResource
{
    const OBJECT_NAME = 'reserve.hold';

    const CREATED_BY_APPLICATION = 'application';
    const CREATED_BY_STRIPE = 'stripe';

    const REASON_CHARGE = 'charge';
    const REASON_STANDALONE = 'standalone';

    const SOURCE_TYPE_BANK_ACCOUNT = 'bank_account';
    const SOURCE_TYPE_CARD = 'card';
    const SOURCE_TYPE_FPX = 'fpx';
}
