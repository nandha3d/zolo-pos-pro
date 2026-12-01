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
    'trusted_outbound_hosts' => array_filter(explode(',', (string) env(
        'ZOLO_TRUSTED_OUTBOUND_HOSTS',
        'api.stripe.com,api.razorpay.com,api-m.paypal.com,api-m.sandbox.paypal.com,api.twilio.com,api.textlocal.in,gw-apic-gov.gazt.gov.sa'
    ))),
];
