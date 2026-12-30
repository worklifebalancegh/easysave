<?php

namespace App\Services\Finance;

use App\Models\CustomerLedgerEntry;
use App\Models\FinancialReconciliationException;
use App\Models\FinancialReconciliationRun;
use App\Models\LedgerAccount;
use App\Models\LedgerEntry;
use App\Models\LedgerTransaction;
use App\Models\Payment;
use App\Models\PaymentReconciliation;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class DailyFinancialReconciliationService
{
    private int $checks = 0;
    private int $failedChecks = 0;

    public function __construct(
        private readonly ReconciliationCheckRecorder $recorder,
        private readonly CustomerSubledgerIntegrityService $subledgerIntegrity
    ) {}

    // public function run(
    //     User $officer,
    //     CarbonImmutable $date
    // ): FinancialReconciliationRun {
    //     $this->checks = 0;
    //     $this->failedChecks = 0;
    //
    //     // Financial reporting day is based on Ghana time.
    //     // Store and compare UTC timestamps in the database.
    //     $localEnd = $date
    //         ->setTimezone('Africa/Accra')
    //         ->endOfDay();
    //
    //     $cutoff = $localEnd->utc();
    //
    //     $run = new FinancialReconciliationRun();
    //
    //     $run->forceFill([
    //         'run_reference' => (string) Str::uuid(),
    //         'as_of_date' => $localEnd->toDateString(),
    //         'status' => 'running',
    //         'initiated_by' => $officer->id,
    //         'started_at' => now(),
    //     ])->save();
    //
    //     try {
    //         $this->checkJournals($run, $cutoff);
    //         $this->checkApprovedPayments($run, $cutoff);
    //         $this->checkCustomerLiability($run, $cutoff);
    //
    //         $run->forceFill([
    //             'status' => $this->failedChecks === 0
    //                 ? 'completed'
    //                 : 'completed_with_exceptions',
    //             'total_checks' => $this->checks,
    //             'failed_checks' => $this->failedChecks,
    //             'passed_checks' =>
    //                 $this->checks - $this->failedChecks,
    //             'completed_at' => now(),
    //             'summary' => [
    //                 'currency' => 'GHS',
    //                 'cutoff_utc' => $cutoff->toIso8601String(),
    //                 'scope' => 'internal_ledger_reconciliation',
    //                 'external_wallet_balance_verified' => false,
    //             ],
    //         ])->save();
    //
    //     } catch (Throwable $e) {
    //         $run->forceFill([
    //             'status' => 'failed',
    //             'completed_at' => now(),
    //             'summary' => [
    //                 'error_type' => get_class($e),
    //                 'scope' => 'internal_ledger_reconciliation',
    //             ],
    //         ])->save();
    //
    //         throw $e;
    //     }
    //
    //     return $run->fresh();
    // }



    public function run(
        User $officer,
        CarbonImmutable $date
    ): FinancialReconciliationRun {
        abort_unless(
            $officer->can('finance.reconciliation.run'),
            403
        );

        if (DB::transactionLevel() !== 0) {
            throw new RuntimeException(
                'Reconciliation requires its own database transaction.'
            );
        }

        $localDate = $date->setTimezone('Africa/Accra');

        $today = CarbonImmutable::now('Africa/Accra')
            ->startOfDay();

        if ($localDate->startOfDay()->greaterThanOrEqualTo($today)) {
            throw new RuntimeException(
                'Only completed financial reporting days may be reconciled.'
            );
        }

        $cutoff = $localDate->endOfDay()->utc();

        $run = new FinancialReconciliationRun();

        $run->forceFill([
            'run_reference' => (string) Str::uuid(),
            'as_of_date' => $localDate->toDateString(),
            'cutoff_at' => $cutoff,
            'engine_version' => '2.0',
            'scope' => 'internal_ledger_reconciliation',
            'status' => 'running',
            'initiated_by' => $officer->id,
            'started_at' => now(),
        ])->save();

        try {
            DB::statement(
                'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ'
            );

            DB::transaction(function () use ($run, $cutoff) {
                app(\App\Services\Finance\FinancialOperationLock::class)->acquire(\App\Services\Finance\FinancialOperationLock::PAYOUT_INTEGRITY);
                $run->forceFill([
                    'snapshot_started_at' => now(),
                    'snapshot_metadata' => [
                        'isolation' => 'REPEATABLE READ',
                        'timezone' => 'Africa/Accra',
                        'currency' => 'GHS',
                    ],
                ])->save();

                /*
                 * All financial source reads must use the
                 * same database connection and transaction.
                 */

                $this->checkJournals($run, $cutoff);

                $this->checkApprovedPayments($run, $cutoff);

                $this->checkCustomerLiability($run, $cutoff);
                $this->checkPayoutPayable($run, $cutoff);
                $this->checkPayoutSourceOutflow($run, $cutoff);

                $this->subledgerIntegrity->check(
                    $run,
                    $cutoff
                );

                $this->checkOrphanedJournals(
                    $run,
                    $cutoff
                );

                $counts = $run->checks()
                    ->selectRaw('result, COUNT(*) AS total')
                    ->groupBy('result')
                    ->pluck('total', 'result');

                $passed = (int) ($counts['passed'] ?? 0);
                $failed = (int) ($counts['failed'] ?? 0);
                $notEvaluated = (int) (
                    $counts['not_evaluated'] ?? 0
                );

                $run->forceFill([
                    'status' => $failed === 0
                        && $notEvaluated === 0
                        && $passed > 0
                            ? 'completed'
                            : 'completed_with_exceptions',

                    'total_checks' =>
                        $passed + $failed + $notEvaluated,

                    'passed_checks' => $passed,
                    'failed_checks' => $failed,
                    'not_evaluated_checks' => $notEvaluated,
                    'completed_at' => now(),

                    'summary' => [
                        'currency' => 'GHS',
                        'cutoff_utc' => $cutoff->toIso8601String(),
                        'scope' => $run->scope,
                        'engine_version' => '2.0',
                        'external_wallet_balance_verified' => false,
                    ],
                ])->save();

            }, 1);

        } catch (\Throwable $e) {
            FinancialReconciliationRun::query()
                ->whereKey($run->id)
                ->where('status', 'running')
                ->update([
                    'status' => 'failed',
                    'completed_at' => now(),
                    'summary' => json_encode([
                        'error_type' => get_class($e),
                        'scope' => 'internal_ledger_reconciliation',
                    ]),
                ]);

            throw $e;
        }

        return $run->fresh();
    }


    private function checkJournals(
        FinancialReconciliationRun $run,
        CarbonImmutable $cutoff
    ): void {
        LedgerTransaction::query()
            ->where('posted_at', '<=', $cutoff)
            ->orderBy('id')
            ->chunkById(200, function ($journals) use ($run) {
                foreach ($journals as $journal) {
                    $entries = LedgerEntry::query()
                        ->where('ledger_transaction_id', $journal->id)
                        ->get(['side', 'amount']);

                    $debits = 0;
                    $credits = 0;
                    $valid = $entries->count() >= 2;

                    foreach ($entries as $entry) {
                        $amount = Money::toPesewas(
                            (string) $entry->amount
                        );

                        if ($amount <= 0) {
                            $valid = false;
                            continue;
                        }

                        if ($entry->side === 'debit') {
                            $debits += $amount;
                        } elseif ($entry->side === 'credit') {
                            $credits += $amount;
                        } else {
                            $valid = false;
                        }
                    }

                    $this->check(
                        $run,
                        $valid
                            && $debits > 0
                            && $debits === $credits,
                        'GL_UNBALANCED',
                        'Journal is incomplete, invalid or unbalanced.',
                        'ledger_transactions',
                        $journal->id,
                        $debits,
                        $credits
                    );

                    if ($journal->transaction_type === 'payout_reservation') {
                        $reservationValid = true;
                        try {
                            app(LedgerJournalSealService::class)->assertSealValid($journal);
                            app(PayoutReservationJournalIntegrityService::class)->assertPosted($journal);
                        } catch (\RuntimeException | \InvalidArgumentException $exception) {
                            report($exception);
                            $reservationValid = false;
                        }
                        $this->check($run, $reservationValid, 'PAYOUT_RESERVATION_INTEGRITY',
                            'Reservation journal seal and payout linkage must be valid.',
                            'ledger_transactions', (int) $journal->id, severity: 'critical');
                    }
                    if ($journal->transaction_type === 'payout_settlement') {
                        $valid = true;
                        try {
                            app(LedgerJournalSealService::class)->assertSealValid($journal);
                            app(PayoutSettlementJournalIntegrityService::class)->assertPosted($journal);
                        } catch (\RuntimeException | \InvalidArgumentException $exception) {
                            report($exception);
                            $valid = false;
                        }
                        $this->check($run,$valid,'PAYOUT_SETTLEMENT_INTEGRITY',
                            'Settlement seal and payout linkage must be valid.',
                            'ledger_transactions',(int) $journal->id,severity:'critical');
                    }
                    if ($journal->transaction_type === 'payout_reservation_reversal') {
                        $valid = true;
                        try {
                            app(LedgerJournalSealService::class)->assertSealValid($journal);
                            app(PayoutReversalJournalIntegrityService::class)->assertPosted($journal);
                        } catch (\RuntimeException | \InvalidArgumentException $exception) {
                            report($exception);
                            $valid = false;
                        }
                        $this->check($run,$valid,'PAYOUT_REVERSAL_INTEGRITY',
                            'Reversal seal, original reservation and closed payout must agree.',
                            'ledger_transactions',(int)$journal->id,severity:'critical');
                    }
                }
            });
    }

    private function checkApprovedPayments(
        FinancialReconciliationRun $run,
        CarbonImmutable $cutoff
    ): void {
        Payment::query()
            ->where('status', 'approved')
            ->where(function ($query) use ($cutoff) {
                $query->where('verified_at', '<=', $cutoff)
                    ->orWhereNull('verified_at');
            })
            ->orderBy('id')
            ->chunkById(100, function ($payments) use ($run, $cutoff) {
                foreach ($payments as $payment) {
                    $this->checkPayment(
                        $run,
                        $payment,
                        $cutoff
                    );
                }
            });
    }

    private function checkPayment(
        FinancialReconciliationRun $run,
        Payment $payment,
        CarbonImmutable $cutoff
    ): void {
        $amount = Money::toPesewas(
            (string) $payment->amount
        );

        $journal = LedgerTransaction::query()
            ->where('payment_id', $payment->id)
            ->where('posted_at', '<=', $cutoff)
            ->first();

        $this->check(
            $run,
            $journal !== null,
            'PAYMENT_NO_LEDGER',
            'Approved payment has no posted journal.',
            'payments',
            $payment->id
        );

        $reconciliation = PaymentReconciliation::query()
            ->where('payment_id', $payment->id)
            ->first();

        $wallet = $reconciliation
            ? WalletTransaction::query()
                ->find($reconciliation->wallet_transaction_id)
            : null;

        $walletValid = $wallet !== null
            && $wallet->status === 'consumed'
            && $wallet->transaction_type === 'credit'
            && $wallet->payment_destination_id
                === $payment->payment_destination_id
            && $wallet->currency === $payment->currency
            && Money::toPesewas((string) $wallet->amount)
                === $amount
            && filled($wallet->verified_at)
            && filled($wallet->verified_by)
            && filled($reconciliation->matched_by);

        $this->check(
            $run,
            $walletValid,
            'PAYMENT_RECONCILIATION_INVALID',
            'Approved payment has invalid wallet reconciliation.',
            'payments',
            $payment->id
        );

        $allocations = DB::table('contribution_allocations')
            ->where('payment_id', $payment->id)
            ->pluck('amount');

        $allocated = 0;

        foreach ($allocations as $value) {
            $allocated += Money::toPesewas((string) $value);
        }

        $this->check(
            $run,
            $allocated === $amount,
            'ALLOCATION_MISMATCH',
            'Payment amount differs from installment allocations.',
            'payments',
            $payment->id,
            $amount,
            $allocated
        );

        if ($journal) {
            $liabilityAccount = LedgerAccount::query()
                ->where('code', '2001')
                ->where('currency', 'GHS')
                ->firstOrFail();

            $credits = LedgerEntry::query()
                ->where('ledger_transaction_id', $journal->id)
                ->where('ledger_account_id', $liabilityAccount->id)
                ->where('side', 'credit')
                ->get();

            $credit = $credits->count() === 1
                ? $credits->first()
                : null;

            $subledger = $credit
                ? CustomerLedgerEntry::query()
                    ->where('ledger_entry_id', $credit->id)
                    ->first()
                : null;

            $valid = $journal->transaction_type === 'contribution'
                && $credit !== null
                && Money::toPesewas((string) $credit->amount)
                    === $amount
                && $subledger !== null
                && $subledger->ledger_transaction_id === $journal->id
                && $subledger->user_id === $payment->user_id
                && $subledger->savings_challenge_id
                    === $payment->savings_challenge_id
                && $subledger->side === 'credit'
                && Money::toPesewas((string) $subledger->amount)
                    === $amount;

            $this->check(
                $run,
                $valid,
                'CUSTOMER_ATTRIBUTION_INVALID',
                'Contribution liability is not correctly attributed.',
                'payments',
                $payment->id
            );
        }

        $receiptExists = DB::table('payment_receipts')
            ->where('payment_id', $payment->id)
            ->exists();

        $this->check(
            $run,
            $receiptExists,
            'RECEIPT_MISSING',
            'Approved contribution has no payment receipt.',
            'payments',
            $payment->id
        );

        $this->check(
            $run,
            $payment->verified_at !== null
                && $payment->verified_at <= $cutoff,
            'PAYMENT_VERIFICATION_DATE_INVALID',
            'Approved payment has an invalid verification date.',
            'payments',
            $payment->id
        );
    }

    private function checkPayoutSourceOutflow(FinancialReconciliationRun $run, CarbonImmutable $cutoff): void
    {
        // Internal only: compare recorded settled instructions against settlement cash credits by source.
        $totals = DB::table('payout_disbursements')->where('status','settled')->where('settled_at','<=',$cutoff)
            ->selectRaw('source_account_id, SUM(amount) AS total')->groupBy('source_account_id')->get();
        foreach ($totals as $row) {
            $expected = bcadd((string)$row->total,'0.00',2);
            $actual = '0.00';
            foreach (DB::table('ledger_entries as e')->join('ledger_transactions as j','j.id','=','e.ledger_transaction_id')
                ->where('j.transaction_type','payout_settlement')->where('j.posted_at','<=',$cutoff)
                ->where('j.metadata->source_account_id',(int)$row->source_account_id)->where('e.side','credit')
                ->select('e.amount')->cursor() as $entry) {
                $actual = bcadd($actual,(string)$entry->amount,2);
            }
            $this->recorder->record(run:$run,code:'PAYOUT_SOURCE_OUTFLOW_MISMATCH',referenceType:'external_financial_accounts',
                referenceId:(int)$row->source_account_id,result:bccomp($expected,$actual,2)===0?'passed':'failed',
                description:'Recorded settled instructions must equal internal settlement credits by source account.',
                expected:$expected,actual:$actual,severity:'critical',version:1);
        }
    }

    private function checkPayoutPayable(FinancialReconciliationRun $run, CarbonImmutable $cutoff): void
    {
        $account = LedgerAccount::query()->where('code','2003')->where('currency','GHS')->firstOrFail();
        $gl = '0.00';
        foreach (DB::table('ledger_entries as e')->join('ledger_transactions as j','j.id','=','e.ledger_transaction_id')
            ->where('e.ledger_account_id',$account->id)->where('j.posted_at','<=',$cutoff)
            ->select('e.side','e.amount')->cursor() as $line) {
            $gl = $line->side === 'credit' ? bcadd($gl,(string)$line->amount,2) : bcsub($gl,(string)$line->amount,2);
        }
        $expected = '0.00';
        $valid = $account->type === 'liability';
        // As-of posting history, not today's mutable request status.
        foreach (DB::table('savings_payout_postings')->where('posted_at','<=',$cutoff)
            ->select('posting_type','currency','amount')->cursor() as $posting) {
            if ($posting->currency !== 'GHS' || !in_array($posting->posting_type,['reservation','settlement','reservation_reversal'],true)
                || bccomp((string)$posting->amount,'0.00',2) <= 0) {
                $valid = false;
                continue;
            }
            $expected = $posting->posting_type === 'reservation'
                ? bcadd($expected,(string)$posting->amount,2) : bcsub($expected,(string)$posting->amount,2);
        }
        $passed = $valid && bccomp($expected,'0.00',2) >= 0 && bccomp($gl,$expected,2) === 0;
        $this->recorder->record(run:$run,code:'PAYOUT_PAYABLE_MISMATCH',referenceType:'ledger_accounts',
            referenceId:(int)$account->id,result:$passed?'passed':'failed',
            description:'Withdrawals payable must equal reservations less settlements and reversals at the cutoff.',
            expected:$expected,actual:$gl,severity:'critical',version:1);
    }

    private function checkCustomerLiability(
        FinancialReconciliationRun $run,
        CarbonImmutable $cutoff
    ): void {
        $account = LedgerAccount::query()
            ->where('code', '2001')
            ->where('currency', 'GHS')
            ->firstOrFail();

        $gl = 0;

        DB::table('ledger_entries as e')
            ->join(
                'ledger_transactions as t',
                't.id',
                '=',
                'e.ledger_transaction_id'
            )
            ->where('e.ledger_account_id', $account->id)
            ->where('t.posted_at', '<=', $cutoff)
            ->orderBy('e.id')
            ->select('e.id', 'e.side', 'e.amount')
            ->chunkById(500, function ($entries) use (&$gl) {
                foreach ($entries as $entry) {
                    $amount = Money::toPesewas(
                        (string) $entry->amount
                    );

                    $gl += $entry->side === 'credit'
                        ? $amount
                        : -$amount;
                }
            }, 'e.id', 'id');

        $customerTotal = 0;

        CustomerLedgerEntry::query()
            ->where('posted_at', '<=', $cutoff)
            ->orderBy('id')
            ->chunkById(500, function ($entries) use (&$customerTotal) {
                foreach ($entries as $entry) {
                    $amount = Money::toPesewas(
                        (string) $entry->amount
                    );

                    $customerTotal += $entry->side === 'credit'
                        ? $amount
                        : -$amount;
                }
            });

        $this->check(
            $run,
            $gl === $customerTotal,
            'CUSTOMER_GL_MISMATCH',
            'GL savings liability differs from customer subledger.',
            'ledger_accounts',
            $account->id,
            $gl,
            $customerTotal
        );
    }

    // private function check(
    //     FinancialReconciliationRun $run,
    //     bool $passed,
    //     string $code,
    //     string $description,
    //     string $referenceType,
    //     int $referenceId,
    //     ?int $expected = null,
    //     ?int $actual = null
    // ): void {
    //     $this->checks++;
    //
    //     if ($passed) {
    //         return;
    //     }
    //
    //     $this->failedChecks++;
    //
    //     $exception = new FinancialReconciliationException();
    //
    //     $exception->forceFill([
    //         'financial_reconciliation_run_id' => $run->id,
    //         'exception_code' => $code,
    //         'severity' => 'high',
    //         'reference_type' => $referenceType,
    //         'reference_id' => $referenceId,
    //         'description' => $description,
    //         'expected_amount' => $expected === null
    //             ? null
    //             : $this->signedDecimal($expected),
    //         'actual_amount' => $actual === null
    //             ? null
    //             : $this->signedDecimal($actual),
    //         'status' => 'open',
    //     ])->save();
    // }


    private function check(
        FinancialReconciliationRun $run,
        bool $passed,
        string $code,
        string $description,
        string $referenceType,
        int $referenceId,
        ?int $expected = null,
        ?int $actual = null,
        array $evidence = [],
        string $severity = 'high'
    ): void {
        $this->recorder->record(
            run: $run,
            code: $code,
            referenceType: $referenceType,
            referenceId: $referenceId,
            result: $passed ? 'passed' : 'failed',
            description: $description,
            expected: $expected === null
                ? null
                : $this->signedDecimal($expected),
            actual: $actual === null
                ? null
                : $this->signedDecimal($actual),
            evidence: $evidence,
            severity: $severity,
            version: 1
        );
    }


    private function signedDecimal(int $pesewas): string
    {
        return ($pesewas < 0 ? '-' : '')
            . Money::toDecimal(abs($pesewas));
    }



    private function checkOrphanedJournals(
        FinancialReconciliationRun $run,
        CarbonImmutable $cutoff
    ): void {
        DB::table('ledger_transactions as t')
            ->leftJoin(
                'payments as p',
                'p.id',
                '=',
                't.payment_id'
            )
            ->where('t.transaction_type', 'contribution')
            ->where('t.posted_at', '<=', $cutoff)
            ->select([
                't.id',
                't.payment_id',
                'p.id as source_payment_id',
                'p.status as payment_status',
                'p.verified_at',
                'p.amount',
                'p.currency',
            ])
            ->chunkById(200, function ($journals) use (
                $run,
                $cutoff
            ) {
                foreach ($journals as $journal) {
                    $valid = $journal->source_payment_id !== null
                        && $journal->payment_status === 'approved'
                        && $journal->verified_at !== null
                        && CarbonImmutable::parse(
                            $journal->verified_at,
                            'UTC'
                        )->lessThanOrEqualTo($cutoff)
                        && $journal->currency === 'GHS';

                    $this->recorder->record(
                        run: $run,
                        code: 'ORPHANED_CONTRIBUTION_JOURNAL',
                        referenceType: 'ledger_transactions',
                        referenceId: $journal->id,
                        result: $valid ? 'passed' : 'failed',
                        description:
                            'Contribution journal must reference an approved payment.',
                        evidence: [
                            'payment_id' => $journal->payment_id,
                            'payment_status' =>
                                $journal->payment_status,
                        ],
                        severity: 'critical'
                    );
                }
            }, 't.id', 'id');
    }


}
