<?php

namespace S2MemberPro\Stripe\Util;

interface LoggerInterface
{
    public function error($message, array $context = []);
}
