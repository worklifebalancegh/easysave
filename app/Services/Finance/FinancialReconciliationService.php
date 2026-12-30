<?php

namespace App\Services\Finance;

use App\Models\CustomerLedgerEntry;
use App\Models\FinancialReconciliationException;
use App\Models\FinancialReconciliationRun;
use App\Models\LedgerEntry;
use App\Models\LedgerTransaction;
use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class FinancialReconciliationService
{
    public function run(
        User $officer,
        CarbonImmutable $asOf
    ): FinancialReconciliationRun {
        // Legacy engine: share the gate with the active daily engine.
        return DB::transaction(function () use ($officer, $asOf) {
            app(\App\Services\Finance\FinancialOperationLock::class)->acquire(\App\Services\Finance\FinancialOperationLock::PAYOUT_INTEGRITY);
            return $this->runLocked($officer, $asOf);
        });
    }

    private function runLocked(User $officer, CarbonImmutable $asOf): FinancialReconciliationRun
    {
        $run = new FinancialReconciliationRun();

        $run->forceFill([
            'run_reference' => (string) Str::uuid(),
            'as_of_date' => $asOf->toDateString(),
            'status' => 'running',
            'initiated_by' => $officer->id,
            'started_at' => now(),
        ])->save();

        $checks = 0;
        $failures = 0;

        // Use the end of the selected date in UTC for this example.
        // In production, derive it from the reporting timezone.
        $cutoff = $asOf->endOfDay();

        try {
            // 1. Verify that every journal is balanced.
            LedgerTransaction::query()
                ->where('posted_at', '<=', $cutoff)
                ->orderBy('id')
                ->chunkById(200, function ($journals) use (
                    $run, &$checks, &$failures
                ) {
                    foreach ($journals as $journal) {
                        $checks++;

                        $entries = LedgerEntry::query()
                            ->where('ledger_transaction_id', $journal->id)
                            ->get(['side', 'amount']);

                        $debits = 0;
                        $credits = 0;

                        foreach ($entries as $entry) {
                            $amount = $this->cents($entry->amount);

                            if ($entry->side === 'debit') {
                                $debits += $amount;
                            } elseif ($entry->side === 'credit') {
                                $credits += $amount;
                            } else {
                                $failures++;
                                $this->exception(
                                    $run,
                                    'GL_INVALID_SIDE',
                                    'Invalid ledger entry side.',
                                    'ledger_transactions',
                                    $journal->id
                                );
                            }
                        }

                        if ($entries->count() < 2 ||
                            $debits !== $credits ||
                            $debits === 0) {
                            $failures++;

                            $this->exception(
                                $run,
                                'GL_UNBALANCED',
                                'Journal debits and credits do not balance.',
                                'ledger_transactions',
                                $journal->id,
                                $debits,
                                $credits
                            );
                        }
                    }
                });

            // 2. Verify approved payments.
            Payment::query()
                ->where('status', 'approved')
                ->where('verified_at', '<=', $cutoff)
                ->orderBy('id')
                ->chunkById(200, function ($payments) use (
                    $run, &$checks, &$failures
                ) {
                    foreach ($payments as $payment) {
                        $checks++;

                        $journal = LedgerTransaction::query()
                            ->where('payment_id', $payment->id)
                            ->first();

                        if (!$journal) {
                            $failures++;

                            $this->exception(
                                $run,
                                'PAYMENT_NO_LEDGER',
                                'Approved payment has no journal.',
                                'payments',
                                $payment->id
                            );
                        }

                        $reconciliation = DB::table(
                            'payment_reconciliations'
                        )->where('payment_id', $payment->id)->first();

                        if (!$reconciliation) {
                            $failures++;

                            $this->exception(
                                $run,
                                'PAYMENT_NO_RECONCILIATION',
                                'Approved payment has no wallet reconciliation.',
                                'payments',
                                $payment->id
                            );
                        }

                        $allocated = DB::table(
                            'contribution_allocations'
                        )
                            ->where('payment_id', $payment->id)
                            ->pluck('amount')
                            ->sum(fn ($amount) => $this->cents($amount));

                        if ($allocated !== $this->cents($payment->amount)) {
                            $failures++;

                            $this->exception(
                                $run,
                                'ALLOCATION_MISMATCH',
                                'Payment and installment allocations differ.',
                                'payments',
                                $payment->id,
                                $this->cents($payment->amount),
                                $allocated
                            );
                        }
                    }
                });

            // 3. Compare savings liability to customer subledger.
            $liabilityAccountId = DB::table('ledger_accounts')
                ->where('code', '2001')
                ->value('id');

            if (!$liabilityAccountId) {
                throw new RuntimeException(
                    'Customer savings liability account 2001 is missing.'
                );
            }

            $checks++;

            $glEntries = DB::table('ledger_entries as le')
                ->join(
                    'ledger_transactions as lt',
                    'lt.id',
                    '=',
                    'le.ledger_transaction_id'
                )
                ->where('le.ledger_account_id', $liabilityAccountId)
                ->where('lt.posted_at', '<=', $cutoff)
                ->select('le.side', 'le.amount')
                ->get();

            $glBalance = $glEntries->sum(
                fn ($entry) => $this->cents($entry->amount)
                    * ($entry->side === 'credit' ? 1 : -1)
            );

            $subledgerBalance = CustomerLedgerEntry::query()
                ->where('posted_at', '<=', $cutoff)
                ->get(['side', 'amount'])
                ->sum(
                    fn ($entry) => $this->cents($entry->amount)
                        * ($entry->side === 'credit' ? 1 : -1)
                );

            if ($glBalance !== $subledgerBalance) {
                $failures++;

                $this->exception(
                    $run,
                    'CUSTOMER_GL_MISMATCH',
                    'General ledger and customer subledger do not agree.',
                    'ledger_accounts',
                    $liabilityAccountId,
                    $glBalance,
                    $subledgerBalance
                );
            }

            $run->forceFill([
                'status' => $failures === 0
                    ? 'completed'
                    : 'completed_with_exceptions',
                'total_checks' => $checks,
                'passed_checks' => max(0, $checks - $failures),
                'failed_checks' => $failures,
                'completed_at' => now(),
            ])->save();

        } catch (\Throwable $exception) {
            $run->forceFill([
                'status' => 'failed',
                'completed_at' => now(),
            ])->save();

            throw $exception;
        }

        return $run;
    }

    private function exception(
        FinancialReconciliationRun $run,
        string $code,
        string $description,
        string $type,
        int $id,
        ?int $expected = null,
        ?int $actual = null
    ): void {
        $exception = new FinancialReconciliationException();

        $exception->forceFill([
            'financial_reconciliation_run_id' => $run->id,
            'exception_code' => $code,
            'severity' => 'high',
            'reference_type' => $type,
            'reference_id' => $id,
            'description' => $description,
            'expected_amount' => $expected === null
                ? null : $this->ghs($expected),
            'actual_amount' => $actual === null
                ? null : $this->ghs($actual),
            'status' => 'open',
        ])->save();
    }

    private function cents(string $amount): int
    {
        if (!preg_match('/^\d{1,13}\.\d{2}$/', $amount)) {
            throw new RuntimeException('Invalid financial amount.');
        }

        [$whole, $fraction] = explode('.', $amount);

        return ((int) $whole * 100) + (int) $fraction;
    }

    private function ghs(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $absolute = abs($cents);

        return $sign . intdiv($absolute, 100) . '.' .
            str_pad(
                (string) ($absolute % 100),
                2,
                '0',
                STR_PAD_LEFT
            );
    }
}
