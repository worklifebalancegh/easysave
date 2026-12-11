<?php

return [

    'timezone' => 'Africa/Accra',

    'consent_version' => '1.0',

    'consent_text' =>
        'I authorize EasySaveGH to send optional communications '
        . 'through the categories and channels I select. '
        . 'I may withdraw this permission at any time. '
        . 'Essential account, security and financial transaction '
        . 'communications are managed separately.',

    'defaults' => [

        'savings_reminders' => [
            'database' => true,
            'mail' => true,
            'sms' => false,
            'whatsapp' => false,
        ],

        'savings_progress' => [
            'database' => true,
            'mail' => true,
            'whatsapp' => false,
        ],

        'marketing' => [
            'database' => false,
            'mail' => false,
            'sms' => false,
            'whatsapp' => false,
        ],

        'education' => [
            'database' => false,
            'mail' => false,
        ],

    ],

    'reminders' => [

        'default_frequency' => 'due',

        'default_time' => '08:00',

        'frequencies' => [
            'due',
            'weekly',
            'monthly',
        ],

        'allowed_times' => [
            '07:00',
            '08:00',
            '09:00',
            '12:00',
            '15:00',
            '17:00',
            '18:00',
            '19:00',
        ],

    ],

    'channels' => [

        'database' => [
            'enabled' => true,
            'label' => 'In-app notifications',
        ],

        'mail' => [
            'enabled' => true,
            'label' => 'Email',
        ],

        'sms' => [
            'enabled' => false,
            'label' => 'SMS',
        ],

        'whatsapp' => [
            'enabled' => false,
            'label' => 'WhatsApp',
        ],

    ],

];
