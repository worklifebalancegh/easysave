
<?php

namespace App\Services\Finance\Statements;

use App\Models\ExternalStatement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ExternalStatementValidationService
{
    public function validate(ExternalStatement $statement): array
    {
        $disk = Storage::disk($statement->source_disk);

        $sourceExists = $disk->exists($statement->source_path);

        $hash = $sourceExists
            ? hash_file(
                'sha256',
                $disk->path($statement->source_path)
            )
            : false;

        $totals = DB::table('external_statement_transactions')
            ->where('external_statement_id', $statement->id)
            ->selectRaw("
                COUNT(*) AS transaction_count,
                COALESCE(SUM(
                    CASE WHEN direction = 'credit'
                    THEN amount ELSE 0 END
                ), 0.00) AS credits,
                COALESCE(SUM(
                    CASE WHEN direction = 'debit'
                    THEN amount ELSE 0 END
                ), 0.00) AS debits
            ")
            ->first();

        $expectedClosing = bcsub(
            bcadd(
                $statement->opening_balance,
                (string) $totals->credits,
                2
            ),
            (string) $totals->debits,
            2
        );

        $invalidTransactions = DB::table(
            'external_statement_transactions'
        )
            ->where('external_statement_id', $statement->id)
            ->where(function ($query) use ($statement) {
                $query
                    ->where(
                        'external_financial_account_id',
                        '!=',
                        $statement->external_financial_account_id
                    )
                    ->orWhere('currency', '!=', $statement->currency)
                    ->orWhere('amount', '<=', 0)
                    ->orWhere(
                        'transaction_at',
                        '<',
                        $statement->period_start_at
                    )
                    ->orWhere(
                        'transaction_at',
                        '>=',
                        $statement->period_end_at
                    );
            })
            ->exists();

        $previous = ExternalStatement::query()
            ->where(
                'external_financial_account_id',
                $statement->external_financial_account_id
            )
            ->where('status', 'verified')
            ->where(
                'period_end_at',
                '<=',
                $statement->period_start_at
            )
            ->latest('period_end_at')
            ->first();

        $continuity = $previous
            ? $previous->period_end_at->equalTo(
                $statement->period_start_at
            )
            && bccomp(
                $previous->closing_balance,
                $statement->opening_balance,
                2
            ) === 0
            : null;

        $checks = [
            'source_integrity' => is_string($hash)
                && hash_equals($statement->source_hash, $hash),

            'transaction_count' =>
                (int) $totals->transaction_count
                    === (int) $statement->transaction_count,

            'credit_total' => bccomp(
                $statement->total_credits,
                (string) $totals->credits,
                2
            ) === 0,

            'debit_total' => bccomp(
                $statement->total_debits,
                (string) $totals->debits,
                2
            ) === 0,

            'closing_balance' => bccomp(
                $expectedClosing,
                $statement->closing_balance,
                2
            ) === 0,

            'transaction_integrity' => !$invalidTransactions,

            'statement_continuity' => $continuity,
        ];

        return [
            'passed' => !in_array(false, $checks, true),
            'checks' => $checks,
            'expected_closing_balance' => $expectedClosing,
            'first_statement' => $previous === null,
            'previous_statement_id' => $previous?->id,
        ];
    }
}
