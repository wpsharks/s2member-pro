<?php
//261202.2158 Bundled stripe-php 19.4.2 uses the private S2MemberPro\Stripe namespace; keep upstream runtime files and object maps together.

//261215.1914 Load private SDK classes on demand using its Composer PSR-4 layout, without requiring Composer on the site.
spl_autoload_register(function ($class) {
    $prefix = 'S2MemberPro\\Stripe\\';
    if (0 !== strpos($class, $prefix)) {
        return;
    }

    $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
    if (!preg_match('~\A[A-Za-z_][A-Za-z0-9_]*(?:/[A-Za-z_][A-Za-z0-9_]*)*\z~', $relative)) {
        return;
    }

    //261215.1914 ReasonRequest shares Reason.php in stripe-php 19.4.2, rather than having its own PSR-4 file.
    if ('ReasonRequest' === $relative) {
        $relative = 'Reason';
    }

    $file = __DIR__ . '/lib/' . $relative . '.php';
    if (is_file($file)) {
        require_once $file;
    }
}, true, true);
