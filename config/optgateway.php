<?php

/**
 * Catalogue des canaux OPTGateway exposés à l'UI dépôt.
 *
 * Clés API `methods` : mobile_money | illicocash | card | pepele
 * Opérateurs mobile_money (déduits du numéro côté PSP) : mpesa | orange | airtel | afrimoney
 *
 * Doc : https://docs.optgateway.com — montants USD / CDF.
 */
return [
    'channels' => [
        'orange' => [
            'label' => 'Orange Money',
            'hint' => 'Push USSD · Mobile money',
            'group' => 'mobile_money',
            'api_methods' => ['mobile_money'],
            'requires_phone' => true,
            'validate_operator_prefix' => true,
            'currencies' => ['USD', 'CDF'],
            'min' => ['USD' => 1.0, 'CDF' => 1000],
            'max' => ['USD' => 5000.0, 'CDF' => 1_000_000],
        ],
        'airtel' => [
            'label' => 'Airtel Money',
            'hint' => 'Push USSD · Mobile money',
            'group' => 'mobile_money',
            'api_methods' => ['mobile_money'],
            'requires_phone' => true,
            'validate_operator_prefix' => true,
            'currencies' => ['USD', 'CDF'],
            'min' => ['USD' => 1.0, 'CDF' => 1000],
            'max' => ['USD' => 5000.0, 'CDF' => 1_000_000],
        ],
        'mpesa' => [
            'label' => 'M-Pesa',
            'hint' => 'Push USSD · Mobile money',
            'group' => 'mobile_money',
            'api_methods' => ['mobile_money'],
            'requires_phone' => true,
            'validate_operator_prefix' => true,
            'currencies' => ['USD', 'CDF'],
            'min' => ['USD' => 1.0, 'CDF' => 1000],
            'max' => ['USD' => 5000.0, 'CDF' => 1_000_000],
        ],
        'afrimoney' => [
            'label' => 'Afrimoney',
            'hint' => 'Push USSD · Mobile money',
            'group' => 'mobile_money',
            'api_methods' => ['mobile_money'],
            'requires_phone' => true,
            'validate_operator_prefix' => false,
            'currencies' => ['USD', 'CDF'],
            'min' => ['USD' => 1.0, 'CDF' => 1000],
            'max' => ['USD' => 5000.0, 'CDF' => 1_000_000],
        ],
        'illicocash' => [
            'label' => 'Illicocash',
            'hint' => 'Code SMS sur la page OPTGateway',
            'group' => 'illicocash',
            'api_methods' => ['illicocash'],
            'requires_phone' => true,
            'validate_operator_prefix' => false,
            'currencies' => ['USD', 'CDF'],
            'min' => ['USD' => 1.0, 'CDF' => 1000],
            'max' => ['USD' => 5000.0, 'CDF' => 1_000_000],
        ],
        'card' => [
            'label' => 'Carte Visa / Mastercard',
            'hint' => 'Saisie sécurisée sur le checkout OPTGateway',
            'group' => 'card',
            'api_methods' => ['card'],
            'requires_phone' => false,
            'validate_operator_prefix' => false,
            'currencies' => ['USD', 'CDF'],
            'min' => ['USD' => 2.0, 'CDF' => 1000],
            'max' => ['USD' => 5000.0, 'CDF' => 1_000_000],
        ],
        'pepele' => [
            'label' => 'Pepele Mobile',
            'hint' => 'Trust Merchant Bank · PIN sur Pepele',
            'group' => 'pepele',
            'api_methods' => ['pepele'],
            'requires_phone' => false,
            'validate_operator_prefix' => false,
            'currencies' => ['USD', 'CDF'],
            'min' => ['USD' => 1.0, 'CDF' => 1000],
            'max' => ['USD' => 5000.0, 'CDF' => 1_000_000],
        ],
        // Canal générique : laisse le client choisir sur la page OPTGateway.
        'mobile_money' => [
            'label' => 'Mobile Money (tous opérateurs)',
            'hint' => 'Choix sur la page OPTGateway',
            'group' => 'mobile_money',
            'api_methods' => ['mobile_money'],
            'requires_phone' => true,
            'validate_operator_prefix' => false,
            'currencies' => ['USD', 'CDF'],
            'min' => ['USD' => 1.0, 'CDF' => 1000],
            'max' => ['USD' => 5000.0, 'CDF' => 1_000_000],
        ],
    ],

    /*
    | Devise du dépôt portefeuille Salang (ledger wallet = USD).
    | CDF reste supporté côté PSP / métadonnées ; ne pas créditer CDF brut sur le ledger USD.
    */
    'deposit_currency' => 'USD',
];
