<?php

return [
    // A dry run never contacts Arkesel. Live delivery requires both switches.
    'live_enabled' => env('ARKESEL_SMS_ENABLED', false),
    'dry_run' => env('ARKESEL_SMS_DRY_RUN', true),
    'api_key' => env('ARKESEL_SMS_API_KEY'),
    'sender' => env('ARKESEL_SMS_SENDER_ID', 'Easy WLB'),
    'batch_limit' => 100,
    'preview_minutes' => 15,
    'queue_minutes' => 30,
];
