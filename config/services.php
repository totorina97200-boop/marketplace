<?php

return [

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // STRIPE
    'stripe' => [
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        'currency' => env('STRIPE_CURRENCY', 'eur'),
        'platform_fee_percent' => (float) env('STRIPE_PLATFORM_FEE_PERCENT', 10),
        'maximum_amount_minor' => 99_999_999,

        // Pays légal de la plateforme : à configurer après vérification.
        'connect_country' => env('STRIPE_CONNECT_COUNTRY'),
    ],

    'cj' => [
        'enabled' => (bool) env('CJ_API_ENABLED', false),
        'base_url' => env('CJ_API_BASE_URL', 'https://developers.cjdropshipping.com/api2.0/v1'),
        'api_key' => env('CJ_API_KEY'),
        'image_hosts' => [
            'cf.cjdropshipping.com',
            'oss-cf.cjdropshipping.com',
            'cc-west-usa.oss-us-west-1.aliyuncs.com',
        ],
    ],

    'delivery' => [
        'origin_code' => env('DELIVERY_ORIGIN_CODE', 'MQ'),
        'timezone' => env('DELIVERY_TIMEZONE', 'America/Martinique'),
        'fx_enabled' => (bool) env('DELIVERY_ECB_FX_ENABLED', false),
        'fx_max_age_hours' => (int) env('DELIVERY_FX_MAX_AGE_HOURS', 120),
    ],

];
