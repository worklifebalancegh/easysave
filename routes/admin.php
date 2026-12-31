
<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\KycDocumentController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\SavingsProductController;
use App\Http\Controllers\Admin\SavingsAgreementController;
use App\Http\Controllers\Admin\SavingsChallengeController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\PaymentDestinationController;
use App\Http\Controllers\Admin\WalletTransactionController;
use App\Http\Controllers\Admin\WalletStatementController;
use App\Http\Controllers\Admin\PaymentReconciliationController;
use App\Http\Controllers\Admin\PaymentDestinationVerificationController;
use App\Http\Controllers\Admin\FinanceDashboardController;
use App\Http\Controllers\Admin\FinancialReconciliationController;
use App\Http\Controllers\Admin\FinancialExceptionController;

use App\Http\Controllers\Admin\Finance\ExternalFinanceDashboardController;
use App\Http\Controllers\Admin\Finance\ExternalFinancialAccountController;
use App\Http\Controllers\Admin\Finance\ExternalStatementController;
use App\Http\Controllers\Admin\Finance\ExternalMatchProposalController;
use App\Http\Controllers\Admin\Finance\ExternalReconciliationController;
use App\Http\Controllers\Admin\Finance\FinancialAuditController;

use App\Http\Controllers\Admin\ProfileCorrectionController;
use App\Http\Controllers\Admin\CustomerBeneficiaryController;
use App\Http\Controllers\Admin\CustomerPayoutAccountController;
use App\Http\Controllers\Admin\SavingsOperationsController;
use App\Http\Controllers\Admin\SavingsMaturityController;
use App\Http\Controllers\Admin\SavingsPayoutController;
use App\Http\Controllers\Admin\PayoutDisbursementController;
use App\Http\Controllers\Admin\PayoutSettlementController;
use App\Http\Controllers\Admin\PayoutReversalController;
use App\Http\Controllers\Admin\SavingsChallengeCompletionController;



Route::middleware([
    'web',
    'auth',
    'verified',
    'is_active',
    'force_password_change',
    'role:admin|support_officer|support_manager',
    'permission:support.tickets.view',
])
->prefix('admin/support')
->name('admin.support.')
->group(function () {

    Route::get('/', [
        \App\Http\Controllers\Admin\SupportTicketController::class,
        'index',
    ])->name('index');

    Route::get('/{ticket}', [
        \App\Http\Controllers\Admin\SupportTicketController::class,
        'show',
    ])->name('show');

    Route::post('/{ticket}/reply', [
        \App\Http\Controllers\Admin\SupportTicketController::class,
        'reply',
    ])
        ->middleware([
            'permission:support.tickets.reply',
            'throttle:30,1',
        ])
        ->name('reply');

    Route::patch('/{ticket}/assign', [
        \App\Http\Controllers\Admin\SupportTicketController::class,
        'assign',
    ])
        ->middleware('permission:support.tickets.assign')
        ->name('assign');

    Route::patch('/{ticket}/priority', [
        \App\Http\Controllers\Admin\SupportTicketController::class,
        'prioritize',
    ])
        ->middleware('permission:support.tickets.prioritize')
        ->name('prioritize');

    Route::get('/{ticket}/attachments/{attachment}', [
        \App\Http\Controllers\Admin\SupportTicketController::class,
        'download',
    ])
        ->middleware([
            'permission:support.attachments.download',
            'throttle:30,1',
        ])
        ->name('attachments.download');
});





Route::middleware(['web', 'auth', 'verified', 'is_active', 'force_password_change', \App\Http\Middleware\EnsureAdministrativeAreaAccess::class])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {

        Route::get(
          '/dashboard',
        [DashboardController::class, 'index']
        )->middleware('permission:admin.dashboard.view')
            ->name('dashboard');

        Route::get(
            '/customers',
            [CustomerController::class, 'index']
        )->middleware('permission:customers.view')
            ->name('customers.index');

        Route::get(
            '/customers/{customer}',
            [CustomerController::class, 'show']
        )->middleware('permission:customers.view')
            ->name('customers.show');

        Route::get(
            '/customers/{customer}/review',
            [CustomerController::class, 'review']
        )
            ->middleware([
                'permission:customers.view',
                'password.confirm',
            ])
            ->name('customers.review');

        Route::patch(
            '/customers/{customer}/approve',
            [CustomerController::class, 'approve']
        )->middleware(['permission:customers.approve', 'password.confirm'])
         ->name('customers.approve');

        Route::patch(
            '/customers/{customer}/reject',
            [CustomerController::class, 'reject']
        )->middleware(['permission:customers.reject', 'password.confirm'])
         ->name('customers.reject');

        Route::patch(
            '/customers/{customer}/kyc',
            [CustomerController::class, 'updateKyc']
        )->middleware(['permission:kyc.review', 'password.confirm'])
         ->name('customers.kyc.update');

        Route::get(
            '/kyc/documents/{document}',
            [KycDocumentController::class, 'show']
        )->middleware('permission:kyc.documents.view')
         ->name('kyc.documents.show');


         Route::patch(
              '/customers/{customer}/suspend',
              [CustomerController::class, 'suspend']
          )
              ->middleware([
                  'permission:customers.view',
                  'permission:customers.suspend',
                  'password.confirm',
                  'throttle:5,1',
              ])
              ->name('customers.suspend');

          Route::patch(
              '/customers/{customer}/reinstate',
              [CustomerController::class, 'reinstate']
          )
              ->middleware([
                  'permission:customers.view',
                  'permission:customers.reinstate',
                  'password.confirm',
                  'throttle:5,1',
              ])
              ->name('customers.reinstate');

          Route::get(
                '/savings-operations',
                [SavingsOperationsController::class, 'index']
            )
                ->middleware([
                    'permission:savings-challenges.view',
                ])
                ->name('savings-operations.index');



        Route::prefix('savings-challenges/{challenge}/maturity')
          ->name('savings-maturity.')
          ->middleware([
              'permission:savings-challenges.view',
              'permission:savings-maturity.view',
          ])
          ->group(function () {

              Route::get(
                  '/',
                  [SavingsMaturityController::class, 'show']
              )->name('show');

              Route::post(
                  '/',
                  [SavingsMaturityController::class, 'store']
              )
                  ->middleware([
                      'permission:savings-maturity.record',
                      'password.confirm',
                      'throttle:10,1',
                  ])
                  ->name('store');

              Route::post(
                  '/confirm',
                  [SavingsMaturityController::class, 'confirm']
              )
                  ->middleware([
                      'permission:savings-maturity.confirm',
                      'password.confirm',
                      'throttle:5,1',
                  ])
                  ->name('confirm');
        });


        Route::post(
        '/savings-challenges/{challenge}/complete',
        [SavingsChallengeCompletionController::class, 'store']
    )
        ->middleware([
            'permission:savings-challenges.complete',
            'password.confirm',
            'throttle:5,1',
        ])
        ->name('savings-challenges.complete');





        // Route::get(
        //     '/savings-payouts',
        //     [SavingsPayoutController::class, 'index']
        // )
        //     ->middleware('permission:savings-payouts.view')
        //     ->name('savings-payouts.index');



         //Corrections
        Route::get('/profile-corrections', [
            ProfileCorrectionController::class,
            'index',
        ])
            ->middleware(
                'permission:profile-corrections.view'
            )
            ->name('profile-corrections.index');

        Route::get('/profile-corrections/{correction}', [
            ProfileCorrectionController::class,
            'show',
        ])
            ->middleware(
                'permission:profile-corrections.view'
            )
            ->name('profile-corrections.show');

        Route::patch('/profile-corrections/{correction}/review', [
            ProfileCorrectionController::class,
            'review',
        ])
            ->middleware([
                'permission:profile-corrections.view',
                'permission:profile-corrections.review',
                'password.confirm',
                'throttle:20,1',
            ])
            ->name('profile-corrections.review');


        //Beneficiary
        Route::get('/customers/{customer}/beneficiaries', [
            CustomerBeneficiaryController::class,
            'index',
        ])
            ->middleware([
                'permission:customer-beneficiaries.view',
                'password.confirm',
            ])
            ->name('customers.beneficiaries.index');


        //Payouts
        Route::prefix('payout-accounts')
            ->name('payout-accounts.')
            ->group(function () {

                Route::get('/', [
                    CustomerPayoutAccountController::class,
                    'index',
                ])
                    ->middleware(
                        'permission:customer-payout-accounts.view'
                    )
                    ->name('index');

                Route::middleware([
                    'permission:customer-payout-accounts.view',
                    'permission:customer-payout-accounts.verify',
                    'password.confirm',
                ])->group(function () {

                    Route::get('/{account}', [
                        CustomerPayoutAccountController::class,
                        'show',
                    ])->name('show');

                    Route::post('/{account}/review', [
                        CustomerPayoutAccountController::class,
                        'review',
                    ])
                        ->middleware('throttle:10,1')
                        ->name('review');
                });
            });




         // Audit
         Route::get('/audit-logs', [
             AuditLogController::class, 'index'
         ])
         ->middleware('permission:audit-logs.view')
         ->name('audit-logs.index');

         Route::get('/savings-products', [
            SavingsProductController::class, 'index'
        ])->middleware('permission:savings-products.manage')
          ->name('savings-products.index');

        Route::get('/savings-products/{product}/edit', [
            SavingsProductController::class, 'edit'
        ])->middleware('permission:savings-products.manage')
          ->name('savings-products.edit');

        Route::put('/savings-products/{product}', [
            SavingsProductController::class, 'update'
        ])->middleware('permission:savings-products.manage')
          ->name('savings-products.update');

        Route::patch('/savings-products/{product}/status', [
            SavingsProductController::class, 'changeStatus'
        ])->middleware('permission:savings-products.manage')
          ->name('savings-products.status');

        Route::get(
            '/savings-products/{product}/agreements',
            [SavingsAgreementController::class, 'index']
        )->middleware('permission:savings-agreements.manage')
          ->name('savings-agreements.index');

        Route::post(
            '/savings-products/{product}/agreements',
            [SavingsAgreementController::class, 'store']
        )->middleware('permission:savings-agreements.manage')
          ->name('savings-agreements.store');

        Route::patch(
            '/savings-products/{product}/agreements/{agreement}/publish',
            [SavingsAgreementController::class, 'publish']
        )->middleware('permission:savings-agreements.manage')
          ->name('savings-agreements.publish');

        Route::get('/savings-challenges', [
            SavingsChallengeController::class, 'index'
        ])->middleware('permission:savings-challenges.view')
          ->name('savings-challenges.index');

        Route::get('/savings-challenges/{challenge}', [
            SavingsChallengeController::class, 'show'
        ])->middleware('permission:savings-challenges.view')
          ->name('savings-challenges.show');

        Route::patch('/savings-challenges/{challenge}/activate', [
            SavingsChallengeController::class, 'activate'
        ])->middleware(['permission:savings-challenges.activate', 'password.confirm', 'throttle:10,1'])
          ->name('savings-challenges.activate');

        Route::patch('/savings-challenges/{challenge}/reject', [
            SavingsChallengeController::class, 'reject'
        ])->middleware(['permission:savings-challenges.reject', 'password.confirm', 'throttle:10,1'])
          ->name('savings-challenges.reject');

        Route::get('/payments', [
            PaymentController::class, 'index'
        ])->middleware('permission:payments.view')
          ->name('payments.index');

        Route::get('/payments/{payment}', [
            PaymentController::class, 'show'
        ])->middleware('permission:payments.view')
          ->name('payments.show');

        Route::patch('/payments/{payment}/approve', [
            PaymentController::class, 'approve'
        ])->middleware(['permission:payments.approve', 'password.confirm', 'throttle:10,1'])
          ->name('payments.approve');

        Route::patch('/payments/{payment}/reject', [
            PaymentController::class, 'reject'
        ])->middleware(['permission:payments.reject', 'password.confirm', 'throttle:10,1'])
          ->name('payments.reject');


        Route::get('/payment-destinations', [
            PaymentDestinationController::class, 'index'
        ])->middleware('permission:payment-destinations.view')
          ->name('payment-destinations.index');

        Route::post('/payment-destinations', [
            PaymentDestinationController::class, 'store'
        ])->middleware('permission:payment-destinations.create')
          ->name('payment-destinations.store');

        Route::patch('/payment-destinations/{destination}/activate', [
            PaymentDestinationController::class, 'activate'
        ])->middleware('permission:payment-destinations.activate')
          ->name('payment-destinations.activate');

        Route::patch('/payment-destinations/{destination}/deactivate', [
            PaymentDestinationController::class, 'deactivate'
        ])->middleware('permission:payment-destinations.activate')
          ->name('payment-destinations.deactivate');

        Route::get('/wallet-transactions', [
            WalletTransactionController::class, 'index'
        ])->middleware('permission:wallet-transactions.view')
          ->name('wallet-transactions.index');

        Route::post('/wallet-transactions', [
            WalletTransactionController::class, 'store'
        ])->middleware('permission:wallet-transactions.record')
          ->name('wallet-transactions.store');

        Route::patch('/wallet-transactions/{transaction}/verify', [
            WalletTransactionController::class, 'verify'
        ])->middleware('permission:wallet-transactions.verify')
          ->name('wallet-transactions.verify');

        // Wallet statements
        Route::get('/wallet-statements', [
            WalletStatementController::class, 'index'
        ])->middleware('permission:wallet-statements.view')
          ->name('wallet-statements.index');

        Route::post('/wallet-statements', [
            WalletStatementController::class, 'store'
        ])->middleware('permission:wallet-statements.manage')
          ->name('wallet-statements.store');

        Route::get('/wallet-statements/{batch}/download', [
            WalletStatementController::class, 'download'
        ])->middleware('permission:wallet-statements.view')
          ->name('wallet-statements.download');

        // Reconciliation
        Route::get('/payment-reconciliation', [
            PaymentReconciliationController::class, 'index'
        ])->middleware('permission:payments.reconcile')
          ->name('payment-reconciliation.index');

        Route::post('/payment-reconciliation', [
            PaymentReconciliationController::class, 'store'
        ])->middleware('permission:payments.reconcile')
          ->name('payment-reconciliation.store');

        Route::get(
            '/payment-destinations/{destination}/evidence',
            [PaymentDestinationVerificationController::class, 'evidence']
        )->middleware('permission:payment-destinations.verify')
         ->name('payment-destinations.evidence');

        Route::patch(
            '/payment-destinations/{destination}/verify',
            [PaymentDestinationVerificationController::class, 'verify']
        )->middleware('permission:payment-destinations.verify')
         ->name('payment-destinations.verify');

        Route::get('/finance', [
            FinanceDashboardController::class,
            'index',
        ])
            ->middleware('permission:finance.dashboard.view')
            ->name('finance.index');

        Route::get('/finance/ledger', [
            FinanceDashboardController::class,
            'ledger',
        ])
            ->middleware('permission:finance.ledger.view')
            ->name('finance.ledger');

        Route::get('/finance/customers', [
            FinanceDashboardController::class,
            'customers',
        ])
            ->middleware('permission:finance.customer-balances.view')
            ->name('finance.customers');


        Route::prefix('finance')->name('finance.')->group(function () {

            Route::get('/reconciliation', [
                FinancialReconciliationController::class,
                'index',
            ])->name('reconciliation.index');

            Route::get('/reconciliation/{run}', [
                FinancialReconciliationController::class,
                'show',
            ])->name('reconciliation.show');

            Route::get('/exceptions', [
                FinancialExceptionController::class,
                'index',
            ])->name('exceptions.index');

            Route::get('/exceptions/{exception}', [
                FinancialExceptionController::class,
                'show',
            ])->name('exceptions.show');

            Route::post('/exceptions/{exception}/investigate', [
                FinancialExceptionController::class,
                'investigate',
            ])->name('exceptions.investigate');

            Route::post('/exceptions/{exception}/submit', [
                FinancialExceptionController::class,
                'submit',
            ])->name('exceptions.submit');

            // Do not enable this route in production until
            // confirming-run coverage validation is implemented.
            Route::post('/exceptions/{exception}/approve', [
                FinancialExceptionController::class,
                'approve',
            ])->name('exceptions.approve');

            Route::post('/exceptions/{exception}/reject', [
                FinancialExceptionController::class,
                'reject',
            ])->name('exceptions.reject');
        });





});

        Route::middleware(['web', 'auth', 'verified', 'is_active', 'force_password_change', 'role:admin|Finance Recorder|Finance Verifier|Reconciliation Officer|Finance Approver'])
          ->prefix('admin/finance/external')
          ->name('admin.finance.external.')
          ->group(function () {

              Route::get(
                  '/',
                  [ExternalFinanceDashboardController::class, 'index']
              )->middleware('permission:finance.external-reconciliation.view')
                  ->name('index');

              // External financial accounts

              Route::get(
                  '/accounts',
                  [ExternalFinancialAccountController::class, 'index']
              )->middleware('permission:finance.external-accounts.view')
                  ->name('accounts.index');

              Route::get(
                  '/accounts/create',
                  [ExternalFinancialAccountController::class, 'create']
              )->middleware('permission:finance.external-accounts.create')
                  ->name('accounts.create');

              Route::get(
                  '/accounts/{account}',
                  [ExternalFinancialAccountController::class, 'show']
              )->middleware('permission:finance.external-accounts.view')
                  ->name('accounts.show');

              Route::post(
                  '/accounts',
                  [ExternalFinancialAccountController::class, 'store']
              )->middleware('permission:finance.external-accounts.create')
                  ->name('accounts.store');

              Route::post(
                  '/accounts/{account}/verify',
                  [ExternalFinancialAccountController::class, 'verify']
              )->middleware('permission:finance.external-accounts.verify')
                  ->name('accounts.verify');

              Route::post(
                  '/accounts/{account}/transition',
                  [ExternalFinancialAccountController::class, 'transition']
              )->middleware([
                  'permission:finance.external-accounts.verify|finance.external-accounts.suspend|finance.external-accounts.reactivate|finance.external-accounts.close',
                  'throttle:10,1',
              ])->name('accounts.transition');

              // Statement management

              Route::get(
                  '/statements',
                  [ExternalStatementController::class, 'index']
              )->middleware('permission:finance.statements.view')
                  ->name('statements.index');

              Route::get(
                  '/statements/create',
                  [ExternalStatementController::class, 'create']
              )->middleware('permission:finance.statements.import')
                  ->name('statements.create');

              Route::post(
                  '/statements',
                  [ExternalStatementController::class, 'store']
              )->middleware('permission:finance.statements.import')
                  ->name('statements.store');

              Route::get(
                  '/statements/{statement}',
                  [ExternalStatementController::class, 'show']
              )->middleware('permission:finance.statements.view')
                  ->name('statements.show');

              Route::post(
                  '/statements/{statement}/verify',
                  [ExternalStatementController::class, 'verify']
              )->middleware('permission:finance.statements.verify')
                  ->name('statements.verify');

              Route::post(
                  '/statements/{statement}/reject',
                  [ExternalStatementController::class, 'reject']
              )->middleware('permission:finance.statements.verify')
                  ->name('statements.reject');

              Route::get(
                  '/statements/{statement}/download',
                  [ExternalStatementController::class, 'download']
              )->middleware('permission:finance.statements.download')
                  ->name('statements.download');


              Route::post(
                  '/statements/{statement}/original-evidence',
                  [ExternalStatementController::class, 'attachOriginal']
              )->middleware('permission:finance.statements.import')
                  ->name('statements.evidence.original');

              Route::get(
                  '/statements/{statement}/original-evidence',
                  [ExternalStatementController::class, 'downloadOriginal']
              )->middleware('permission:finance.statements.download|finance.statements.verify')
                  ->name('statements.evidence.download-original');

              // Transaction matching

              Route::get(
                  '/matches',
                  [ExternalMatchProposalController::class, 'index']
              )->middleware('permission:finance.external-matches.view')
                  ->name('matches.index');

              Route::get(
                  '/transactions/{transaction}/candidates',
                  [ExternalMatchProposalController::class, 'candidates']
              )->middleware('permission:finance.external-matches.create')
                  ->name('matches.candidates');

              Route::post(
                  '/transactions/{transaction}/propose',
                  [ExternalMatchProposalController::class, 'store']
              )->middleware('permission:finance.external-matches.create')
                  ->name('matches.store');

              Route::get(
                  '/matches/{proposal}',
                  [ExternalMatchProposalController::class, 'show']
              )->middleware('permission:finance.external-matches.view')
                  ->name('matches.show');

              Route::post(
                  '/matches/{proposal}/approve',
                  [ExternalMatchProposalController::class, 'approve']
              )->middleware('permission:finance.external-matches.verify')
                  ->name('matches.approve');

              Route::post(
                  '/matches/{proposal}/reject',
                  [ExternalMatchProposalController::class, 'reject']
              )->middleware('permission:finance.external-matches.verify')
                  ->name('matches.reject');

              // External reconciliation

              Route::post(
                  '/statements/{statement}/reconcile',
                  [ExternalReconciliationController::class, 'run']
              )->middleware([
                  'permission:finance.external-reconciliation.run',
                  'throttle:6,1',
              ])->name('reconciliation.run');

              Route::get(
                  '/reconciliation/{run}',
                  [ExternalReconciliationController::class, 'show']
              )->middleware('permission:finance.external-reconciliation.view')
                  ->name('reconciliation.show');

              //Audit
              Route::get(
                  '/audit',
                  [FinancialAuditController::class, 'index']
              )->middleware('permission:finance.audit.view')
                  ->name('audit.index');

          });






Route::middleware([
    'web',
    'auth',
    'verified',
    'is_active',
    'force_password_change',
    'permission:savings-payouts.view',
])
    ->prefix('admin/savings-payouts')
    ->name('admin.savings-payouts.')
    ->group(function () {

        Route::get(
            '/',
            [SavingsPayoutController::class, 'index']
        )->name('index');

        Route::get(
            '/{payout}',
            [SavingsPayoutController::class, 'show']
        )->name('show');

        Route::middleware([
            'password.confirm',
            'throttle:10,1',
        ])->group(function () {

            Route::post(
                '/{payout}/claim',
                [SavingsPayoutController::class, 'claim']
            )
                ->middleware(
                    'permission:savings-payouts.review'
                )
                ->name('claim');

            Route::post(
                '/{payout}/recommend',
                [SavingsPayoutController::class, 'recommend']
            )
                ->middleware(
                    'permission:savings-payouts.review'
                )
                ->name('recommend');

            Route::post(
                '/{payout}/authorize',
                [SavingsPayoutController::class, 'authorize']
            )
                ->middleware(
                    'permission:savings-payouts.approve'
                )
                ->name('authorize');

            Route::post(
                '/{payout}/reserve',
                [SavingsPayoutController::class, 'reserve']
            )->middleware('permission:savings-payouts.process')->name('reserve');

            Route::post('/{payout}/disbursement/prepare', [PayoutDisbursementController::class, 'prepare'])->middleware('permission:savings-payouts.process')->name('disbursement.prepare');
            Route::post('/{payout}/disbursement/start', [PayoutDisbursementController::class, 'start'])->middleware('permission:savings-payouts.process')->name('disbursement.start');
            Route::post('/{payout}/disbursement/record', [PayoutDisbursementController::class, 'record'])->middleware('permission:savings-payouts.process')->name('disbursement.record');
            Route::post('/{payout}/disbursement/hold', [PayoutDisbursementController::class, 'hold'])->middleware('permission:savings-payouts.process')->name('disbursement.hold');
            Route::get('/{payout}/disbursement/evidence', [PayoutDisbursementController::class, 'evidence'])->middleware('permission:savings-payouts.process|savings-payouts.settle')->name('disbursement.evidence');
            Route::post('/{payout}/settle', [PayoutSettlementController::class, 'settle'])->middleware('permission:savings-payouts.settle')->name('settle');
            Route::post('/{payout}/reverse-reservation', [PayoutReversalController::class, 'reverse'])->middleware('permission:savings-payouts.settle')->name('reverse-reservation');
            Route::get('/{payout}/reversal-evidence', [PayoutReversalController::class, 'evidence'])->middleware('permission:savings-payouts.settle|savings-payouts.process')->name('reversal-evidence');

            Route::post(
                '/{payout}/reject',
                [SavingsPayoutController::class, 'reject']
            )
                ->middleware(
                    'permission:savings-payouts.approve'
                )
                ->name('reject');

            Route::post(
                '/{payout}/exception',
                [SavingsPayoutController::class, 'flagException']
            )
                ->middleware(
                    'permission:savings-payouts.review|savings-payouts.approve|savings-payouts.exceptions.manage'
                )
                ->name('exception');

            Route::post(
                '/{payout}/reopen',
                [SavingsPayoutController::class, 'reopen']
            )
                ->middleware(
                    'permission:savings-payouts.exceptions.manage'
                )
                ->name('reopen');
        });
    });
