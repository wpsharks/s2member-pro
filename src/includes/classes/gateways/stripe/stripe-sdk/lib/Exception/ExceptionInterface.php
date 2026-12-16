<?php

namespace S2MemberPro\Stripe\Exception;

// TODO: remove this check once we drop support for PHP 5
if (\interface_exists(\Throwable::class, false)) {
    interface ExceptionInterface extends \Throwable {}
} else {
    // phpcs:disable PSR1.Classes.ClassDeclaration.MultipleClasses
    interface ExceptionInterface {}
    // phpcs:enable
}
