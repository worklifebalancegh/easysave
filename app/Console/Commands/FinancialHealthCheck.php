<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;

class FinancialHealthCheck extends Command
{
    protected $signature = 'finance:health-check';

    protected $description =
        'Check essential financial ledger integrity';

    public function handle(): int
    {
        $checks = DB::transaction(function () {

            return [

                'Approved payments without journals' =>
                    $this->missingJournals(),

                'Unbalanced journals' =>
                    $this->unbalancedJournals(),

                'Contribution journals without customer entries' =>
                    $this->missingCustomerEntries(),

                'Contribution journals without account attribution' =>
                    $this->missingAttributions(),

                'Contribution journals without seals' =>
                    $this->missingSeals(),

                'Customer liability difference' =>
                    $this->liabilityDifference(),
            ];
        });

        $rows = [];

        $failed = false;

        foreach ($checks as $check => $result) {

            $passed = bccomp(
                (string) $result,
                '0',
                2
            ) === 0;

            if (!$passed) {
                $failed = true;
            }

            $rows[] = [
                $check,
                $result,
                $passed ? 'PASS' : 'FAIL',
            ];
        }

        $this->table(
            ['Financial check', 'Difference / Count', 'Status'],
            $rows
        );

        if ($failed) {

            $this->error(
                'Financial discrepancies require investigation.'
            );

            return self::FAILURE;
        }

        $this->info(
            'All basic financial health checks passed.'
        );

        return self::SUCCESS;
    }

    private function missingJournals(): int
    {
        return DB::table('payments as p')
            ->leftJoin(
                'ledger_transactions as lt',
                'lt.payment_id',
                '=',
                'p.id'
            )
            ->where('p.status', 'approved')
            ->where('p.method', 'manual_momo')
            ->where(function ($query) {

                $query->whereNull('lt.id')
                    ->orWhere(
                        'lt.transaction_type',
                        '<>',
                        'contribution'
                    );
            })
            ->count();
    }

    private function unbalancedJournals(): int
    {
        $journals = DB::table('ledger_transactions as lt')

            ->leftJoin(
                'ledger_entries as le',
                'le.ledger_transaction_id',
                '=',
                'lt.id'
            )

            ->select('lt.id')

            ->groupBy('lt.id')

            ->havingRaw('COUNT(le.id) < 2')

            ->orHavingRaw("
                SUM(
                    CASE
                        WHEN le.side = 'debit'
                            THEN le.amount
                        WHEN le.side = 'credit'
                            THEN -le.amount
                        ELSE 0
                    END
                ) <> 0
            ");

        return DB::query()
            ->fromSub($journals, 'invalid_journals')
            ->count();
    }

    private function missingCustomerEntries(): int
    {
        return DB::table('ledger_transactions as lt')

            ->leftJoin(
                'customer_ledger_entries as cle',
                'cle.ledger_transaction_id',
                '=',
                'lt.id'
            )

            ->where(
                'lt.transaction_type',
                'contribution'
            )

            ->whereNull('cle.id')

            ->count();
    }

    private function missingAttributions(): int
    {
        return DB::table('ledger_transactions as lt')

            ->leftJoin(
                'contribution_account_attributions as ca',
                'ca.ledger_transaction_id',
                '=',
                'lt.id'
            )

            ->where(
                'lt.transaction_type',
                'contribution'
            )

            ->whereNull('ca.id')

            ->count();
    }

    private function missingSeals(): int
    {
        return DB::table('ledger_transactions as lt')

            ->leftJoin(
                'ledger_journal_seals as js',
                'js.ledger_transaction_id',
                '=',
                'lt.id'
            )

            ->where(
                'lt.transaction_type',
                'contribution'
            )

            ->whereNull('js.id')

            ->count();
    }

    private function liabilityDifference(): string
    {
        $generalLedger = DB::table('ledger_entries as le')

            ->join(
                'ledger_accounts as la',
                'la.id',
                '=',
                'le.ledger_account_id'
            )

            ->where('la.code', '2001')
            ->where('la.currency', 'GHS')

            ->selectRaw("
                COALESCE(
                    SUM(
                        CASE
                            WHEN le.side = 'credit'
                                THEN le.amount
                            ELSE -le.amount
                        END
                    ),
                    0
                ) AS balance
            ")

            ->value('balance');

        $customerLedger = DB::table(
            'customer_ledger_entries'
        )

            ->selectRaw("
                COALESCE(
                    SUM(
                        CASE
                            WHEN side = 'credit'
                                THEN amount
                            ELSE -amount
                        END
                    ),
                    0
                ) AS balance
            ")

            ->value('balance');

        return bcsub(
            (string) $generalLedger,
            (string) $customerLedger,
            2
        );
    }
}
