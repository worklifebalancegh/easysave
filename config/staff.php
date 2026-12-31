<?php

// Role templates limit what the staff manager can assign. Existing role
// permissions are inspected, not silently overwritten.
return [
    'roles' => [
        'customer_service_officer' => ['customers.view','customers.approve','customers.reject','kyc.view','kyc.review','kyc.documents.view','customers.history.view'],
        'savings_officer' => ['savings-challenges.view','savings-challenges.activate','savings-challenges.reject'],
        'payment_review_officer' => ['payments.view','payments.approve','payments.reject'],
        'operations_viewer' => ['admin.dashboard.view','customers.view','savings-challenges.view','payments.view'],
        'support_officer' => ['support.tickets.view','support.tickets.reply','support.tickets.resolve','support.attachments.download'],
        'support_manager' => ['support.tickets.view','support.tickets.reply','support.tickets.resolve','support.attachments.download','support.tickets.assign','support.tickets.prioritize'],
        'payout_review_officer' => ['savings-payouts.view','savings-payouts.review'],
        'payout_approval_officer' => ['savings-payouts.view','savings-payouts.approve'],
        'payout_manager' => ['savings-payouts.view','savings-payouts.exceptions.manage'],
        'payout_processing_officer' => ['savings-payouts.view','savings-payouts.process'],
        'payout_settlement_officer' => ['savings-payouts.view','savings-payouts.settle'],
        'Finance Recorder' => ['finance.external-accounts.view','finance.statements.view','finance.external-reconciliation.view','finance.external-accounts.create','finance.statements.import'],
        'Finance Verifier' => ['finance.external-accounts.view','finance.statements.view','finance.external-reconciliation.view','finance.external-accounts.verify','finance.statements.verify','finance.statements.download','finance.external-matches.view','finance.external-matches.verify','finance.external-accounts.reactivate','finance.external-match-corrections.verify'],
        'Reconciliation Officer' => ['finance.external-accounts.view','finance.statements.view','finance.external-reconciliation.view','finance.statements.download','finance.external-matches.view','finance.external-matches.create','finance.external-reconciliation.run','finance.external-match-corrections.create'],
        'Finance Approver' => ['finance.external-accounts.view','finance.statements.view','finance.external-reconciliation.view','finance.statements.download','finance.external-matches.view','finance.external-matches.verify','finance.external-reconciliation.run','finance.external-accounts.suspend','finance.external-accounts.close','finance.external-match-corrections.verify','finance.audit.view'],
    ],
    // Cross-module additions are deliberately read-only; mutating duties come
    // from one selected role, not arbitrary combinations.
    'extra_permissions' => [
        'admin.dashboard.view','customers.view','customers.history.view',
        'savings-challenges.view','payments.view','finance.dashboard.view',
        'finance.ledger.view','finance.customer-balances.view','finance.reconciliation.view',
    ],
    'core_routes' => [
        'admin.dashboard' => ['admin.dashboard.view'],
        'admin.customers.index' => ['customers.view'],
        'admin.customers.show' => ['customers.view'],
        'admin.customers.review' => ['customers.view'],
        'admin.customers.approve' => ['customers.view','customers.approve'],
        'admin.customers.reject' => ['customers.view','customers.reject'],
        'admin.customers.kyc.update' => ['customers.view','kyc.review','kyc.documents.view'],
        'admin.kyc.documents.show' => ['customers.view','kyc.documents.view'],
        'admin.savings-operations.index' => ['savings-challenges.view'],
        'admin.savings-challenges.index' => ['savings-challenges.view'],
        'admin.savings-challenges.show' => ['savings-challenges.view'],
        'admin.savings-challenges.activate' => ['savings-challenges.view','savings-challenges.activate'],
        'admin.savings-challenges.reject' => ['savings-challenges.view','savings-challenges.reject'],
        'admin.payments.index' => ['payments.view'],
        'admin.payments.show' => ['payments.view'],
        'admin.payments.approve' => ['payments.view','payments.approve'],
        'admin.payments.reject' => ['payments.view','payments.reject'],
        'admin.finance.index' => ['finance.dashboard.view'],
        'admin.finance.ledger' => ['finance.ledger.view'],
        'admin.finance.customers' => ['finance.customer-balances.view'],
        'admin.finance.reconciliation.index' => ['finance.reconciliation.view'],
        'admin.finance.reconciliation.show' => ['finance.reconciliation.view'],
        'admin.finance.exceptions.index' => ['finance.reconciliation.view'],
        'admin.finance.exceptions.show' => ['finance.reconciliation.view'],
    ],
];
