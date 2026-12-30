<?php

return [
    'production' => env('APP_ENV', 'local') === 'production',

    // cookie = strict same-site HttpOnly cookies + CSRF + Origin check
    // hybrid = accepts cookies OR Authorization Bearer / X-Device-Token (cross-PC local dev)
    'auth_mode' => env('HEADWAY_AUTH_MODE', 'hybrid'),

    'frontend_url' => rtrim((string) env('FRONTEND_URL', 'http://localhost:3000'), '/'),
    'cors_allowed_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('CORS_ALLOWED_ORIGINS', env('FRONTEND_URL', 'http://localhost:3000')))
    ))),

    'secret' => (string) env('HEADWAY_APP_SECRET', env('APP_KEY', '')),
    'backup_key' => (string) env('HEADWAY_BACKUP_KEY', ''),

    'catalog_path' => env('HEADWAY_CATALOG_PATH') ?: storage_path('app/private/catalog.json'),
    'content_dir' => env('HEADWAY_CONTENT_DIR') ?: storage_path('app/private/content'),
    'backup_dir' => env('HEADWAY_BACKUP_DIR') ?: storage_path('app/private/backups'),

    'max_concurrent_renders' => (int) env('HEADWAY_MAX_CONCURRENT_RENDERS', 4),

    'session_ttl_ms' => 86400 * 1000,      // 24 hours
    'verify_ttl_ms' => 86400 * 1000,       // 24 hours
    'reset_ttl_ms' => 900 * 1000,          // 15 minutes
    'device_code_ttl_ms' => 900 * 1000,    // 15 minutes
    'page_token_ttl_ms' => 60 * 1000,      // 60 seconds

    'cookies' => [
        'prefix' => env('APP_ENV', 'local') === 'production' ? '__Host-' : '',
        'sid' => 'hbs_sid',
        'device' => 'hbs_device',
        'guest' => 'hbs_guest',
    ],

    'razorpay' => [
        'key_id' => (string) env('RAZORPAY_KEY_ID', ''),
        'key_secret' => (string) env('RAZORPAY_KEY_SECRET', ''),
        'webhook_secret' => (string) env('RAZORPAY_WEBHOOK_SECRET', ''),
    ],

    'mail' => [
        'mailer' => (string) env('MAIL_MAILER', 'log'),
        'host' => (string) env('MAIL_HOST', ''),
        'username' => (string) env('MAIL_USERNAME', ''),
        'resend_api_key' => (string) env('RESEND_API_KEY', ''),
        'from_address' => (string) env('MAIL_FROM_ADDRESS', ''),
        'from_name' => (string) env('MAIL_FROM_NAME', 'Headway Publications'),
    ],

    'support_email' => (string) env('SUPPORT_EMAIL', ''),

    'legal' => [
        'name' => (string) env('LEGAL_NAME', 'Headway Business Solutions LLP'),
        'terms' => (string) env('MEMBERSHIP_TERMS', 'એક સભ્ય માટે એક સક્રિય ઉપકરણ. પુસ્તકો વ્યક્તિગત વાંચન માટે છે.'),
        'refund' => (string) env('REFUND_POLICY', 'સભ્યપદ ખરીદતાં પહેલાં સંચાલક પાસેથી રિફંડની શરતો જાણો.'),
    ],
];

