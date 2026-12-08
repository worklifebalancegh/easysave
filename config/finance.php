<?php

return [
    'exception_resolution_enabled' => env(
        'FINANCE_EXCEPTION_RESOLUTION_ENABLED',
        false
    ),

    'account_hmac_key' => env(
        'FINANCIAL_ACCOUNT_HMAC_KEY'
    ),

    'currency' => 'GHS',

    'timezone' => 'Africa/Accra',

    'statement_max_size_kb' => 20480,

    'financial_statements' => [
        'driver' => 'local',
        'root' => storage_path('app/private/financial-statements'),
        'visibility' => 'private',
        'throw' => true,
    ],
];
