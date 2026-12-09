<?php

return [

    'currency' => 'GHS',

    'maximum_accounts' => 5,

    'account_hmac_key' => env('PAYOUT_ACCOUNT_HMAC_KEY'),

    'mobile_money_providers' => [
        'MTN' => 'MTN Mobile Money',
        'TELECEL' => 'Telecel Cash',
        'AT' => 'AT Money',
    ],

    'banks' => [
        'GCB' => 'GCB Bank',
        'ECOBANK' => 'Ecobank Ghana',
        'ABSA' => 'Absa Bank Ghana',
        'ACCESS' => 'Access Bank Ghana',
        'CALBANK' => 'CalBank',
        'FIDELITY' => 'Fidelity Bank Ghana',
        'GTBANK' => 'Guaranty Trust Bank Ghana',
        'STANBIC' => 'Stanbic Bank Ghana',
        'SCB' => 'Standard Chartered Bank Ghana',
        'UBA' => 'United Bank for Africa Ghana',
        'ZENITH' => 'Zenith Bank Ghana',
        'CBG' => 'Consolidated Bank Ghana',
        'FNB' => 'First National Bank Ghana',
        'REPUBLIC' => 'Republic Bank Ghana',
        'ADB' => 'Agricultural Development Bank',
        'UMB' => 'Universal Merchant Bank',
        'OMNIBSIC' => 'OmniBSIC Bank',
    ],

    'verification_methods' => [
        'provider_name_enquiry' =>
            'Provider Account Name Enquiry',

        'bank_ownership_confirmation' =>
            'Bank Account Ownership Confirmation',

        'provider_ownership_confirmation' =>
            'Provider Account Ownership Confirmation',
    ],

];
