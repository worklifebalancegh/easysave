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


    'requests_enabled' => env(
        'PAYOUT_REQUESTS_ENABLED',
        false
    ),

    'request_preview_lifetime' => 600,

    'currency' => 'GHS',

    'review_enabled' => env(
        'PAYOUT_REVIEW_ENABLED',
        false
    ),

    'review_checklist' => [

        'customer_identity' =>
            'Customer identity and account status verified',

        'kyc' =>
            'Customer KYC evidence reviewed',

        'agreement' =>
            'Accepted savings agreement validated',

        'maturity' =>
            'Contractual maturity confirmed',

        'contributions' =>
            'Savings contributions reconciled',

        'ledger_balance' =>
            'Customer ledger balance verified',

        'financial_exceptions' =>
            'Outstanding financial exceptions checked',

        'payout_account' =>
            'Payout destination ownership verified',

        'payout_amount' =>
            'Gross amount and deductions validated',
    ],

    'exception_codes' => [

        'identity_mismatch' =>
            'Customer identity mismatch',

        'kyc_issue' =>
            'KYC verification issue',

        'agreement_issue' =>
            'Savings agreement issue',

        'maturity_issue' =>
            'Maturity verification issue',

        'ledger_mismatch' =>
            'Customer ledger discrepancy',

        'unreconciled_contribution' =>
            'Unreconciled contribution',

        'destination_issue' =>
            'Payout destination issue',

        'amount_mismatch' =>
            'Payout amount discrepancy',

        'suspected_duplicate' =>
            'Suspected duplicate payout',

        'security_concern' =>
            'Security or fraud concern',

        'other' =>
            'Other operational exception',
    ],



];
