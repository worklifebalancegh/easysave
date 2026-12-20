<?php

return [

    'payout_testing_enabled' => env(
        'DEV_PAYOUT_TESTING_ENABLED',
        false
    ),

    'simulated_date' => env(
        'DEV_SIMULATED_DATE'
    ),

    'allowed_databases' => [
        'easysave',
        'easysavegh_testing',
    ],

    'timezone' => 'Africa/Accra',

];
