<?php

return [
    'version' => '7.8-laravel13',
    'demo_mode' => (bool) env('ZOLO_DEMO_MODE', false),
    'min_php_version' => env('ZOLO_MIN_PHP_VERSION', '8.5.12'),
    'csp_enforce' => (bool) env('ZOLO_CSP_ENFORCE', false),
    'legacy_hash_rehash_on_login' => true,
    'max_upload_bytes' => (int) env('ZOLO_MAX_UPLOAD_BYTES', 5 * 1024 * 1024),
    'max_excel_import_rows' => (int) env('ZOLO_MAX_EXCEL_IMPORT_ROWS', 5000),
    'qr_token_ttl_minutes' => (int) env('ZOLO_QR_TOKEN_TTL_MINUTES', 1440),
    'rate_limits' => [
        'login_per_minute' => 10,
        'pin_per_minute' => 10,
        'api_per_minute' => 120,
    ],
    'webhooks' => [
        'stripe_secret' => env('ZOLO_STRIPE_WEBHOOK_SECRET'),
        'razorpay_secret' => env('ZOLO_RAZORPAY_WEBHOOK_SECRET'),
        'paypal_webhook_id' => env('ZOLO_PAYPAL_WEBHOOK_ID'),
    ],
    'saas_billing' => [
        'stripe_secret' => env('ZOLO_SAAS_STRIPE_WEBHOOK_SECRET'),
        'razorpay_secret' => env('ZOLO_SAAS_RAZORPAY_WEBHOOK_SECRET'),
        'paypal_webhook_id' => env('ZOLO_SAAS_PAYPAL_WEBHOOK_ID'),
        'default_currency' => env('ZOLO_SAAS_DEFAULT_CURRENCY', 'USD'),
        'grace_period_days' => (int) env('ZOLO_SAAS_GRACE_DAYS', 7),
    ],
    'platform' => [
        'session_cookie' => env('PLATFORM_SESSION_COOKIE', 'zolo-platform-session'),
        'support_session_max_minutes' => (int) env('PLATFORM_SUPPORT_MAX_MINUTES', 30),
        'approval_ttl_minutes' => (int) env('PLATFORM_APPROVAL_TTL_MINUTES', 60),
        'external_partner_portal_enabled' => (bool) env('PLATFORM_PARTNER_PORTAL_ENABLED', false),
    ],
    'offline_licensing' => [
        'max_lease_hours' => (int) env('ZOLO_OFFLINE_LEASE_MAX_HOURS', 24),
        'signing_secret_b64' => env('ZOLO_OFFLINE_ED25519_SECRET_B64'),
        'public_key_b64' => env('ZOLO_OFFLINE_ED25519_PUBLIC_B64'),
    ],
    'print_bridge_hmac_secret' => env('PRINT_BRIDGE_HMAC_SECRET'),
    'trusted_outbound_hosts' => array_filter(explode(',', (string) env(
        'ZOLO_TRUSTED_OUTBOUND_HOSTS',
        'api.stripe.com,api.razorpay.com,api-m.paypal.com,api-m.sandbox.paypal.com,api.twilio.com,api.textlocal.in,gw-apic-gov.gazt.gov.sa'
    ))),
];
