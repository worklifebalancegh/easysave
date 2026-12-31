<?php

return [
    // Enable explicitly after a dry run. Never backfill the entire historical database.
    'enabled' => env('CUSTOMER_NOTIFICATIONS_ENABLED', false),
    'start_at' => env('CUSTOMER_NOTIFICATIONS_START_AT'), // YYYY-MM-DD HH:MM:SS, Africa/Accra
    'lookback_days' => 7,
];
