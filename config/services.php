<?php

// config/services.php

return [

    'webhooks' => [
        // FlexPay retiré du flux actif — secret conservé uniquement pour historique.
        'flexpay' => ['secret' => env('FLEXPAY_WEBHOOK_SECRET')],
        'stripe' => ['secret' => env('STRIPE_WEBHOOK_SECRET')],
        'crypto' => ['secret' => env('CRYPTO_WEBHOOK_SECRET')],
        'mobile_money' => ['secret' => env('MOBILE_MONEY_WEBHOOK_SECRET')],
        'payment' => ['secret' => env('PAYMENT_WEBHOOK_SECRET')],
        'optgateway' => ['secret' => env('OPTGATEWAY_WEBHOOK_SECRET')],
    ],

    /*
    |--------------------------------------------------------------------------
    | FlexPay — DÉSACTIVÉ (remplacé par OPTGateway)
    | Les FLEXPAY_* ne sont plus requis au démarrage ni pour initier un paiement.
    |--------------------------------------------------------------------------
    */
    'flexpay' => [
        'enabled' => false,
        'token' => env('FLEXPAY_TOKEN'),
        'merchant_code' => env('FLEXPAY_MERCHANT_CODE'),
        'environment' => env('FLEXPAY_ENV', env('FLEXPAY_ENVIRONMENT', 'sandbox')),
    ],

    /*
    |--------------------------------------------------------------------------
    | OPTGateway (passerelle principale) — Mobile Money RDC + illicocash + cartes
    | Doc : https://docs.optgateway.com
    | Clé : OPTGATEWAY_KEY (sk_test_… local / sk_live_… production) — alias OPTGATEWAY_API_KEY
    | Local : OPTGATEWAY_ENV=sandbox. Production : OPTGATEWAY_ENV=live.
    |--------------------------------------------------------------------------
    */
    'optgateway' => [
        'key' => env('OPTGATEWAY_KEY', env('OPTGATEWAY_API_KEY')),
        'api_key' => env('OPTGATEWAY_API_KEY', env('OPTGATEWAY_KEY')),
        'webhook_secret' => env('OPTGATEWAY_WEBHOOK_SECRET'),
        'merchant_id' => env('OPTGATEWAY_MERCHANT_ID'), // code wallet optionnel
        'base_url' => env('OPTGATEWAY_BASE_URL', 'https://pay.optgateway.com'),
        'environment' => env('OPTGATEWAY_ENV', 'sandbox'),
    ],

    'binance_pay' => [
        'api_key' => env('BINANCE_PAY_API_KEY', env('BINANCE_MERCHANT_API_KEY')),
        'secret' => env('BINANCE_PAY_SECRET', env('BINANCE_MERCHANT_SECRET_KEY')),
        'merchant_id' => env('BINANCE_PAY_MERCHANT_ID'),
        'currency' => env('BINANCE_PAY_CURRENCY', 'USDT'),
        'webhook_url' => env('BINANCE_SERVICE_WEBHOOK_URL'),
    ],
    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Social Authentication
    |--------------------------------------------------------------------------
    */

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', '/auth/google/callback'),
    ],

    'facebook' => [
        'client_id' => env('FACEBOOK_CLIENT_ID'),
        'client_secret' => env('FACEBOOK_CLIENT_SECRET'),
        'redirect' => env('FACEBOOK_REDIRECT_URI', '/auth/facebook/callback'),
    ],

    'twitter' => [
        'client_id' => env('TWITTER_CLIENT_ID'),
        'client_secret' => env('TWITTER_CLIENT_SECRET'),
        'redirect' => env('TWITTER_REDIRECT_URI', '/auth/twitter/callback'),
    ],

    'instagram' => [
        'client_id' => env('INSTAGRAM_CLIENT_ID'),
        'client_secret' => env('INSTAGRAM_CLIENT_SECRET'),
        'redirect' => env('INSTAGRAM_REDIRECT_URI', '/auth/instagram/callback'),
    ],

    'tiktok' => [
        'client_id' => env('TIKTOK_CLIENT_ID'),
        'client_secret' => env('TIKTOK_CLIENT_SECRET'),
        'redirect' => env('TIKTOK_REDIRECT_URI', '/auth/tiktok/callback'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Email Services
    |--------------------------------------------------------------------------
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],
];
