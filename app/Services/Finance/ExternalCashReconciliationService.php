<?php

namespace App\Services\Finance;

use App\Enums\ExternalStatementStatus;
use App\Models\ExternalReconciliationRun;
use App\Models\ExternalStatement;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class ExternalCashReconciliationService
{
    public function run(
        ExternalStatement $statement,
        User $officer
    ): ExternalReconciliationRun {
        abort_unless(
            $officer->can('finance.external-reconciliation.run'),
            403
        );

        if (DB::transactionLevel() !== 0) {
            throw new RuntimeException(
                'External reconciliation requires its own transaction.'
            );
        }

        DB::statement(
            'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ'
        );

        return DB::transaction(function () use (
            $statement,
            $officer
        ) {
            $snapshotStartedAt = now();

            $statement = ExternalStatement::query()
                ->with('account.ledgerAccount')
                ->findOrFail($statement->id);

            abort_unless(
                $statement->status
                    === ExternalStatementStatus::Verified,
                422,
                'Statement must be independently verified.'
            );

            $account = $statement->account;
            $ledgerAccount = $account->ledgerAccount;

            abort_unless(
                $ledgerAccount
                && $ledgerAccount->type === 'asset'
                && $ledgerAccount->currency === $statement->currency,
                422,
                'Invalid external GL account mapping.'
            );

            $glOpening = $this->ledgerBalance(
                $ledgerAccount->id,
                $statement->period_start_at
            );

            $glClosing = $this->ledgerBalance(
                $ledgerAccount->id,
                $statement->period_end_at
            );

            $openingDifference = bcsub(
                $statement->opening_balance,
                $glOpening,
                2
            );

            $closingDifference = bcsub(
                $statement->closing_balance,
                $glClosing,
                2
            );

            $totalTransactions = $statement->transactions()
                ->count();

            $matchedTransactions = DB::table(
                'external_statement_transactions as t'
            )
                ->join(
                    'external_transaction_matches as m',
                    'm.external_statement_transaction_id',
                    '=',
                    't.id'
                )
                ->join(
                    'ledger_entries as e',
                    'e.id',
                    '=',
                    'm.ledger_entry_id'
                )
                ->join(
                    'ledger_transactions as j',
                    'j.id',
                    '=',
                    'e.ledger_transaction_id'
                )
                ->where('t.external_statement_id', $statement->id)
                ->where('e.ledger_account_id', $ledgerAccount->id)
                ->whereColumn('m.matched_amount', 't.amount')
                ->whereColumn('e.amount', 't.amount')
                ->whereRaw("
                    (
                        (t.direction = 'credit' AND e.side = 'debit')
                        OR
                        (t.direction = 'debit' AND e.side = 'credit')
                    )
                ")
                ->where(
                    'j.posted_at',
                    '>=',
                    $statement->period_start_at
                )
                ->where(
                    'j.posted_at',
                    '<',
                    $statement->period_end_at
                )
                ->whereColumn('m.matched_by', '!=', 'm.verified_by')
                ->count();

            $unmatchedTransactions =
                $totalTransactions - $matchedTransactions;

            $periodGlEntries = DB::table('ledger_entries as e')
                ->join(
                    'ledger_transactions as j',
                    'j.id',
                    '=',
                    'e.ledger_transaction_id'
                )
                ->where('e.ledger_account_id', $ledgerAccount->id)
                ->where(
                    'j.posted_at',
                    '>=',
                    $statement->period_start_at
                )
                ->where(
                    'j.posted_at',
                    '<',
                    $statement->period_end_at
                )
                ->count();

            $unmatchedGlEntries =
                $periodGlEntries - $matchedTransactions;

            $reconciled =
                bccomp($openingDifference, '0.00', 2) === 0
                && bccomp($closingDifference, '0.00', 2) === 0
                && $unmatchedTransactions === 0
                && $unmatchedGlEntries === 0
                && $totalTransactions
                    === (int) $statement->transaction_count;

            $run = new ExternalReconciliationRun();

            $run->forceFill([
                'run_reference' => (string) Str::uuid(),
                'external_statement_id' => $statement->id,
                'initiated_by' => $officer->id,

                'provider_opening_balance' =>
                    $statement->opening_balance,

                'provider_closing_balance' =>
                    $statement->closing_balance,

                'gl_opening_balance' => $glOpening,
                'gl_closing_balance' => $glClosing,

                'opening_difference' => $openingDifference,
                'closing_difference' => $closingDifference,

                'total_transactions' => $totalTransactions,
                'matched_transactions' => $matchedTransactions,
                'unmatched_transactions' => $unmatchedTransactions,
                'unmatched_gl_entries' => $unmatchedGlEntries,

                'status' => $reconciled
                    ? 'reconciled'
                    : 'discrepancy',

                'summary' => [
                    'engine_version' => '1.0',
                    'currency' => $statement->currency,
                    'ledger_account_id' => $ledgerAccount->id,
                    'external_account_id' => $account->id,
                    'statement_source_hash' => $statement->source_hash,
                    'period_gl_entries' => $periodGlEntries,
                    'scope' => 'strict_one_to_one_cash_reconciliation',
                ],

                'snapshot_started_at' => $snapshotStartedAt,
                'completed_at' => now(),
                'created_at' => now(),
            ])->save();

            foreach ($unmatchedTransactions as $transaction) {
                $this->findings->record(
                    run: $run,
                    code: 'EXTERNAL_TRANSACTION_UNMATCHED',
                    severity: 'high',
                    subjectType: 'external_statement_transaction',
                    subjectId: $transaction->id,
                    description: 'External transaction has no effective GL match.',
                    expectedAmount: (string) $transaction->amount,
                    actualAmount: '0.00',
                    evidence: [
                        'provider_transaction_id' =>
                            $transaction->provider_transaction_id,
                        'external_financial_account_id' =>
                            $transaction->external_financial_account_id,
                    ]
                );
            }

            return $run;

        }, 1);
    }

    private function ledgerBalance(
        int $ledgerAccountId,
        CarbonInterface $exclusiveCutoff
    ): string {
        $balance = DB::table('ledger_entries as e')
            ->join(
                'ledger_transactions as j',
                'j.id',
                '=',
                'e.ledger_transaction_id'
            )
            ->where('e.ledger_account_id', $ledgerAccountId)
            ->where('j.posted_at', '<', $exclusiveCutoff)
            ->selectRaw("
                COALESCE(SUM(
                    CASE
                        WHEN e.side = 'debit' THEN e.amount
                        WHEN e.side = 'credit' THEN -e.amount
                        ELSE 0
                    END
                ), 0.00) AS balance
            ")
            ->first();

        return (string) $balance->balance;
    }
}
