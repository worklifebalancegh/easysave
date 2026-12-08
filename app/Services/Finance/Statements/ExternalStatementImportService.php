
<?php

namespace App\Services\Finance\Statements;

use App\Models\ExternalFinancialAccount;
use App\Models\ExternalStatement;
use App\Models\ExternalStatementTransaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ExternalStatementImportService
{
    public function __construct(
        private readonly NormalizedCsvStatementParser $parser
    ) {}

    public function import(
        ExternalFinancialAccount $account,
        UploadedFile $file,
        CarbonImmutable $periodStart,
        CarbonImmutable $periodEnd,
        string $openingBalance,
        string $closingBalance,
        User $officer
    ): ExternalStatement {
        abort_unless(
            $officer->can('finance.statements.import'),
            403
        );

        if ($periodStart->greaterThanOrEqualTo($periodEnd)) {
            throw new RuntimeException('Invalid statement period.');
        }

        if ($periodEnd->isFuture()) {
            throw new RuntimeException(
                'Statement period must have ended.'
            );
        }

        foreach ([$openingBalance, $closingBalance] as $balance) {
            if (!preg_match('/^-?\d{1,22}\.\d{2}$/D', $balance)) {
                throw new RuntimeException(
                    'Invalid statement balance.'
                );
            }
        }

        if (!$file->isValid() || $file->getSize() > 20 * 1024 * 1024) {
            throw new RuntimeException(
                'Invalid statement file or file too large.'
            );
        }

        $disk = Storage::disk('financial_statements');

        $path = $file->storeAs(
            'imports/' . now()->format('Y/m'),
            Str::uuid() . '.csv',
            'financial_statements'
        );

        try {
            $absolutePath = $disk->path($path);

            $sourceHash = hash_file('sha256', $absolutePath);

            if ($sourceHash === false) {
                throw new RuntimeException(
                    'Unable to hash statement.'
                );
            }

            $parsed = $this->parser->parse($absolutePath);

            return DB::transaction(function () use (
                $account,
                $officer,
                $periodStart,
                $periodEnd,
                $openingBalance,
                $closingBalance,
                $sourceHash,
                $path,
                $parsed
            ) {
                $account = ExternalFinancialAccount::query()
                    ->lockForUpdate()
                    ->findOrFail($account->id);

                if (
                    $account->status !== 'active'
                    || !$account->verified_at
                    || $account->currency !== 'GHS'
                ) {
                    throw new RuntimeException(
                        'External account is not eligible for import.'
                    );
                }

                $overlap = ExternalStatement::query()
                    ->where(
                        'external_financial_account_id',
                        $account->id
                    )
                    ->where(
                        'period_start_at',
                        '<',
                        $periodEnd->utc()
                    )
                    ->where(
                        'period_end_at',
                        '>',
                        $periodStart->utc()
                    )
                    ->exists();

                if ($overlap) {
                    throw new RuntimeException(
                        'Statement period overlaps an existing import.'
                    );
                }

                $credits = '0.00';
                $debits = '0.00';

                foreach ($parsed->transactions as $transaction) {
                    $date = $transaction['transaction_at'];

                    if (
                        $date->lessThan($periodStart)
                        || $date->greaterThanOrEqualTo($periodEnd)
                    ) {
                        throw new RuntimeException(
                            'Transaction falls outside statement period.'
                        );
                    }

                    if ($transaction['direction'] === 'credit') {
                        $credits = bcadd(
                            $credits,
                            $transaction['amount'],
                            2
                        );
                    } else {
                        $debits = bcadd(
                            $debits,
                            $transaction['amount'],
                            2
                        );
                    }
                }

                $statement = new ExternalStatement();

                $statement->forceFill([
                    'external_financial_account_id' => $account->id,
                    'statement_reference' => (string) Str::uuid(),
                    'period_start_at' => $periodStart->utc(),
                    'period_end_at' => $periodEnd->utc(),
                    'opening_balance' => $openingBalance,
                    'closing_balance' => $closingBalance,
                    'total_credits' => $credits,
                    'total_debits' => $debits,
                    'transaction_count' => count(
                        $parsed->transactions
                    ),
                    'currency' => $account->currency,
                    'source_disk' => 'financial_statements',
                    'source_path' => $path,
                    'source_hash' => $sourceHash,
                    'parser_version' => $parsed->parserVersion,
                    'status' => 'draft',
                    'imported_by' => $officer->id,
                ])->save();

                foreach ($parsed->transactions as $data) {
                    $transaction = new ExternalStatementTransaction();

                    $transaction->forceFill([
                        ...$data,

                        'external_statement_id' => $statement->id,

                        'external_financial_account_id' =>
                            $account->id,

                        'transaction_key' => hash(
                            'sha256',
                            $data['provider_transaction_id']
                        ),

                        'transaction_type' => 'unknown',
                        'currency' => $account->currency,
                        'created_at' => now(),
                    ])->save();
                }

                $statement->forceFill([
                    'status' => 'pending_verification',
                    'submitted_at' => now(),
                ])->save();

                return $statement;

            }, 3);

        } catch (Throwable $e) {
            // Preserve files if a committed record references them.
            if (!ExternalStatement::query()
                ->where('source_path', $path)
                ->exists()) {
                $disk->delete($path);
            }

            throw $e;
        }
    }
}
