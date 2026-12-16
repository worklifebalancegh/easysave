<?php

return [

    'categories' => [
        'general' => 'General Enquiry',
        'account' => 'Account & Profile',
        'kyc' => 'Identity Verification',
        'savings' => 'Savings Challenges',
        'payment' => 'Payments & Contributions',
        'payout' => 'Withdrawals & Payouts',
        'documents' => 'Receipts & Statements',
        'security' => 'Security & Fraud',
        'technical' => 'Technical Issues',
        'complaint' => 'Complaints & Feedback',
    ],

    'priorities' => [
        'low' => 'Low',
        'normal' => 'Normal',
        'high' => 'High',
        'urgent' => 'Urgent',
    ],

    'category_priorities' => [
        'security' => 'urgent',
        'payment' => 'high',
        'payout' => 'high',
    ],

    'attachments' => [
        'disk' => 'local',
        'max_files' => 3,
        'max_size_kb' => 5120,
        'allowed_types' => [
            'jpg',
            'jpeg',
            'png',
        ],
    ],

    'contact' => [
        'email' => env('SUPPORT_EMAIL'),
        'phone' => env('SUPPORT_PHONE'),
        'whatsapp' => env('SUPPORT_WHATSAPP'),
    ],

    'timezone' => 'Africa/Accra',

];
