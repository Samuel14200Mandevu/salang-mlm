<?php
// config/payment.php

return [
    /*
    |--------------------------------------------------------------------------
    | Payment Gateways
    |--------------------------------------------------------------------------
    */

    'gateways' => [
        'crypto' => [
            'enabled' => env('CRYPTO_ENABLED', true),
            'networks' => ['TRC20', 'ERC20', 'BEP20'],
            'default' => env('CRYPTO_DEFAULT_NETWORK', 'TRC20'),
            'api_key' => env('CRYPTO_API_KEY', ''),
            'api_secret' => env('CRYPTO_API_SECRET', ''),
            'webhook_secret' => env('CRYPTO_WEBHOOK_SECRET', ''),
            'base_url' => env('CRYPTO_BASE_URL', 'https://api.coinbase.com/v2'),
        ],
        'mobile_money' => [
            'enabled' => env('MOBILE_MONEY_ENABLED', true),
            // Passerelle active : OPTGateway (mobile_money, illicocash, card, pepele).
            'gateway' => 'optgateway',
            // Libellés admin ; canaux techniques = config/optgateway.php
            'providers' => [
                'Orange Money',
                'Airtel Money',
                'M-Pesa',
                'Afrimoney',
                'Illicocash',
                'Carte Visa/Mastercard',
                'Pepele Mobile',
            ],
            'default' => env('MOBILE_MONEY_DEFAULT_PROVIDER', 'mobile_money'),
            'api_key' => env('MOBILE_MONEY_API_KEY', ''),
            'api_secret' => env('MOBILE_MONEY_API_SECRET', ''),
            'base_url' => env('MOBILE_MONEY_BASE_URL', ''),
        ],
        'bank_transfer' => [
            'enabled' => env('BANK_TRANSFER_ENABLED', true),
            'api_key' => env('BANK_TRANSFER_API_KEY', ''),
            'api_secret' => env('BANK_TRANSFER_API_SECRET', ''),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Transaction Fees
    |--------------------------------------------------------------------------
    */

    'fees' => [
        'crypto' => env('CRYPTO_FEE', 0.5),
        'mobile_money' => env('MOBILE_MONEY_FEE', 1.5),
        'bank_transfer' => env('BANK_TRANSFER_FEE', 0.5),
    ],

    /*
    |--------------------------------------------------------------------------
    | Webhooks
    |--------------------------------------------------------------------------
    */

    'webhooks' => [
        'crypto' => '/webhook/crypto',
        'mobile_money' => '/webhook/mobile-money',
        'bank_transfer' => '/webhook/bank-transfer',
    ],

    /*
    |--------------------------------------------------------------------------
    | Payment Limits
    |--------------------------------------------------------------------------
    */

    'limits' => [
        'min_deposit' => env('MIN_DEPOSIT', 1),
        'max_deposit' => env('MAX_DEPOSIT', 100000),
        'min_withdrawal' => env('MIN_WITHDRAWAL', 10),
        'max_withdrawal' => env('MAX_WITHDRAWAL', 5000),
        'daily_withdrawal_limit' => env('DAILY_WITHDRAWAL_LIMIT', 10000),
        'monthly_withdrawal_limit' => env('MONTHLY_WITHDRAWAL_LIMIT', 50000),
        // Au-delà : 1re validation (status approved) puis 2e validateur différent pour payer.
        'dual_approval_threshold' => (float) env('WITHDRAWAL_DUAL_APPROVAL_THRESHOLD', 200),
    ],

    /*
    |--------------------------------------------------------------------------
    | Alertes admin (cloche + e-mail)
    |--------------------------------------------------------------------------
    */
    'alerts' => [
        'large_deposit_threshold' => (float) env('LARGE_DEPOSIT_ALERT_THRESHOLD', 500),
        'webhook_failure_threshold' => (int) env('PAYMENT_WEBHOOK_FAILURE_ALERT_THRESHOLD', 5),
    ],

    /*
    |--------------------------------------------------------------------------
    | Réconciliation OPTGateway ↔ ledger
    |--------------------------------------------------------------------------
    */
    'reconciliation' => [
        'opt_stale_minutes' => (int) env('OPT_RECON_STALE_MINUTES', 30),
        'opt_lookback_hours' => (int) env('OPT_RECON_LOOKBACK_HOURS', 72),
        'opt_notify' => (bool) env('OPT_RECON_NOTIFY', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Currencies
    |--------------------------------------------------------------------------
    */

    /*
    | Wallet ledger Salang = USD (balance users.wallets.currency).
    | CDF : accepté côté PSP (OPTGateway / caisse) puis converti ou stocké
    | en métadonnée de transaction ; ne pas mélanger les soldes wallet sans taux.
    */
    'currencies' => [
        'default' => 'USD',
        'wallet_ledger' => 'USD',
        'supported' => ['USD', 'CDF', 'EUR', 'GBP', 'CFA'],
        'psp' => ['USD', 'CDF'],
    ],
];