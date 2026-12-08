<?php

namespace App\Services\Finance;

use App\Models\FinancialReconciliationRun;
use App\Models\LedgerAccount;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class CustomerSubledgerIntegrityService
{
    public function __construct(
        private readonly ReconciliationCheckRecorder $recorder
    ) {}

    public function check(
        FinancialReconciliationRun $run,
        CarbonImmutable $cutoff
    ): void {
        $liabilityAccount = LedgerAccount::query()
            ->where('code', '2001')
            ->where('currency', 'GHS')
            ->sole();

        $this->checkLiabilityCoverage(
            $run,
            $cutoff,
            $liabilityAccount->id
        );

        $this->checkSubledgerSources(
            $run,
            $cutoff,
            $liabilityAccount->id
        );

        $this->checkChallengeBalances(
            $run,
            $cutoff
        );
    }

    private function checkLiabilityCoverage(
        FinancialReconciliationRun $run,
        CarbonImmutable $cutoff,
        int $accountId
    ): void {
        DB::table('ledger_entries as e')
            ->join(
                'ledger_transactions as t',
                't.id',
                '=',
                'e.ledger_transaction_id'
            )
            ->leftJoin(
                'customer_ledger_entries as c',
                'c.ledger_entry_id',
                '=',
                'e.id'
            )
            ->where('e.ledger_account_id', $accountId)
            ->where('t.posted_at', '<=', $cutoff)
            ->select([
                'e.id',
                'e.amount',
                'e.side',
                'e.ledger_transaction_id',
                'c.id as customer_entry_id',
                'c.amount as customer_amount',
                'c.side as customer_side',
                'c.ledger_transaction_id as customer_transaction_id',
            ])
            ->chunkById(500, function ($entries) use ($run) {
                foreach ($entries as $entry) {
                    $valid = $entry->customer_entry_id !== null
                        && (int) $entry->ledger_transaction_id
                            === (int) $entry->customer_transaction_id
                        && $entry->side === $entry->customer_side
                        && Money::toPesewas((string) $entry->amount)
                            === Money::toPesewas(
                                (string) $entry->customer_amount
                            );

                    $this->recorder->record(
                        run: $run,
                        code: 'GL_LIABILITY_ATTRIBUTION',
                        referenceType: 'ledger_entries',
                        referenceId: $entry->id,
                        result: $valid ? 'passed' : 'failed',
                        description:
                            'GL liability entry must have matching customer attribution.',
                        expected: (string) $entry->amount,
                        actual: $entry->customer_amount === null
                            ? null
                            : (string) $entry->customer_amount,
                        evidence: [
                            'journal_id' =>
                                $entry->ledger_transaction_id,
                            'customer_entry_id' =>
                                $entry->customer_entry_id,
                            'gl_side' => $entry->side,
                            'customer_side' => $entry->customer_side,
                        ],
                        severity: 'critical'
                    );
                }
            }, 'e.id', 'id');
    }

    private function checkSubledgerSources(
        FinancialReconciliationRun $run,
        CarbonImmutable $cutoff,
        int $accountId
    ): void {
        DB::table('customer_ledger_entries as c')
            ->leftJoin(
                'ledger_entries as e',
                'e.id',
                '=',
                'c.ledger_entry_id'
            )
            ->leftJoin(
                'ledger_transactions as t',
                't.id',
                '=',
                'c.ledger_transaction_id'
            )
            ->leftJoin(
                'savings_challenges as s',
                's.id',
                '=',
                'c.savings_challenge_id'
            )
            ->leftJoin(
                'payments as p',
                'p.id',
                '=',
                't.payment_id'
            )
            ->where('c.posted_at', '<=', $cutoff)
            ->select([
                'c.id',
                'c.user_id',
                'c.savings_challenge_id',
                'c.ledger_transaction_id',
                'c.ledger_entry_id',
                'c.amount',
                'c.side',
                'c.posted_at',
                'e.id as source_entry_id',
                'e.ledger_account_id',
                'e.ledger_transaction_id as source_transaction_id',
                'e.amount as source_amount',
                'e.side as source_side',
                't.id as journal_id',
                't.transaction_type',
                't.posted_at as journal_posted_at',
                's.user_id as challenge_owner_id',
                'p.id as payment_id',
                'p.user_id as payment_owner_id',
                'p.savings_challenge_id as payment_challenge_id',
            ])
            ->chunkById(500, function ($entries) use (
                $run,
                $accountId
            ) {
                foreach ($entries as $entry) {
                    $valid = $entry->source_entry_id !== null
                        && $entry->journal_id !== null
                        && (int) $entry->ledger_account_id
                            === $accountId
                        && (int) $entry->source_transaction_id
                            === (int) $entry->ledger_transaction_id
                        && (int) $entry->challenge_owner_id
                            === (int) $entry->user_id
                        && $entry->source_side === $entry->side
                        && $entry->posted_at === $entry->journal_posted_at
                        && Money::toPesewas(
                            (string) $entry->source_amount
                        ) === Money::toPesewas(
                            (string) $entry->amount
                        );

                    if ($entry->transaction_type === 'contribution') {
                        $valid = $valid
                            && $entry->payment_id !== null
                            && (int) $entry->payment_owner_id
                                === (int) $entry->user_id
                            && (int) $entry->payment_challenge_id
                                === (int) $entry->savings_challenge_id;
                    }

                    $this->recorder->record(
                        run: $run,
                        code: 'SUBLEDGER_SOURCE_INTEGRITY',
                        referenceType: 'customer_ledger_entries',
                        referenceId: $entry->id,
                        result: $valid ? 'passed' : 'failed',
                        description:
                            'Customer ledger entry must match its financial source and owner.',
                        expected: $entry->source_amount === null
                            ? null
                            : (string) $entry->source_amount,
                        actual: (string) $entry->amount,
                        evidence: [
                            'user_id' => $entry->user_id,
                            'challenge_id' =>
                                $entry->savings_challenge_id,
                            'ledger_entry_id' =>
                                $entry->ledger_entry_id,
                            'journal_id' =>
                                $entry->ledger_transaction_id,
                            'payment_id' => $entry->payment_id,
                        ],
                        severity: 'critical'
                    );
                }
            }, 'c.id', 'id');
    }

    private function checkChallengeBalances(
        FinancialReconciliationRun $run,
        CarbonImmutable $cutoff
    ): void {
        /*
         * Contribution-only reconciliation.
         *
         * Compare independently recorded approved payments
         * against contribution credits in the subledger.
         */

        DB::table('savings_challenges')
            ->where('created_at', '<=', $cutoff)
            ->select(['id', 'user_id'])
            ->chunkById(200, function ($challenges) use (
                $run,
                $cutoff
            ) {
                foreach ($challenges as $challenge) {
                    $payments = DB::table('payments')
                        ->where(
                            'savings_challenge_id',
                            $challenge->id
                        )
                        ->where('user_id', $challenge->user_id)
                        ->where('status', 'approved')
                        ->where('verified_at', '<=', $cutoff)
                        ->where('currency', 'GHS')
                        ->where('method', 'manual_momo')
                        ->selectRaw(
                            'COALESCE(SUM(amount), 0.00) AS total'
                        )->first();

                    $credits = DB::table('customer_ledger_entries')
                        ->where(
                            'savings_challenge_id',
                            $challenge->id
                        )
                        ->where('user_id', $challenge->user_id)
                        ->where('entry_type', 'contribution')
                        ->where('side', 'credit')
                        ->where('posted_at', '<=', $cutoff)
                        ->selectRaw(
                            'COALESCE(SUM(amount), 0.00) AS total'
                        )->first();

                    $expected = (string) $payments->total;
                    $actual = (string) $credits->total;

                    $valid = bccomp(
                        $expected,
                        $actual,
                        2
                    ) === 0;

                    $this->recorder->record(
                        run: $run,
                        code: 'CHALLENGE_CONTRIBUTION_MISMATCH',
                        referenceType: 'savings_challenges',
                        referenceId: $challenge->id,
                        result: $valid ? 'passed' : 'failed',
                        description:
                            'Approved manual contributions must equal attributed contribution credits.',
                        expected: $expected,
                        actual: $actual,
                        evidence: [
                            'user_id' => $challenge->user_id,
                            'challenge_id' => $challenge->id,
                        ],
                        severity: 'critical'
                    );
                }
            });
    }
}
