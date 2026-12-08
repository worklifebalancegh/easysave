<?php

namespace App\Services\Finance;

use App\Enums\ExternalStatementStatus;
use App\Models\ExternalStatementTransaction;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ExternalMatchCandidateService
{
    public function findContributionCandidates(
        ExternalStatementTransaction $transaction
    ): Collection {
        $transaction->loadMissing([
            'statement',
            'account',
        ]);

        if (
            $transaction->statement->status
                !== ExternalStatementStatus::Verified

            || $transaction->direction->value !== 'credit'

            || !$transaction->account->payment_destination_id

            || $transaction->account->status !== 'active'

            || (int) $transaction->statement
                ->external_financial_account_id
                !== (int) $transaction->external_financial_account_id

            || $transaction->currency
                !== $transaction->account->currency
        ) {
            return collect();
        }

        return DB::table('wallet_transactions as w')

            ->join(
                'payment_reconciliations as r',
                'r.wallet_transaction_id',
                '=',
                'w.id'
            )

            ->join(
                'payments as p',
                'p.id',
                '=',
                'r.payment_id'
            )

            ->join(
                'ledger_transactions as j',
                'j.payment_id',
                '=',
                'p.id'
            )

            ->join(
                'ledger_entries as e',
                'e.ledger_transaction_id',
                '=',
                'j.id'
            )

            ->join(
                'ledger_accounts as a',
                'a.id',
                '=',
                'e.ledger_account_id'
            )

            ->where(
                'w.provider_transaction_id',
                $transaction->provider_transaction_id
            )

            ->where(
                'w.payment_destination_id',
                $transaction->account->payment_destination_id
            )

            ->whereColumn(
                'p.payment_destination_id',
                'w.payment_destination_id'
            )

            ->where('w.status', 'consumed')
            ->where('p.status', 'approved')

            ->where('w.currency', $transaction->currency)
            ->where('p.currency', $transaction->currency)
            ->where('a.currency', $transaction->currency)
            ->where('a.type', 'asset')

            ->where('w.amount', $transaction->amount)
            ->where('p.amount', $transaction->amount)
            ->where('e.amount', $transaction->amount)

            ->where('j.transaction_type', 'contribution')

            ->where(
                'e.ledger_account_id',
                $transaction->account->ledger_account_id
            )

            ->where('e.side', 'debit')

            ->when(
                $transaction->wallet_transaction_id,
                fn ($query, $walletId) =>
                    $query->where('w.id', $walletId)
            )

            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('external_transaction_matches as m')
                    ->whereColumn('m.ledger_entry_id', 'e.id');
            })

            ->whereNotExists(function ($query) use ($transaction) {
                $query->selectRaw('1')
                    ->from('external_transaction_matches as m')
                    ->where(
                        'm.external_statement_transaction_id',
                        $transaction->id
                    );
            })

            ->select([
                'e.id as ledger_entry_id',
                'e.amount',
                'e.side',
                'j.id as journal_id',
                'j.event_key',
                'j.posted_at',
                'p.id as payment_id',
                'p.payment_code',
                'p.user_id',
                'w.id as wallet_transaction_id',
                'w.provider_transaction_id',
            ])

            ->limit(20)
            ->get()

            // Protect against case-insensitive SQL collations.
            ->filter(
                fn ($candidate) =>
                    $candidate->provider_transaction_id
                        === $transaction->provider_transaction_id
            )

            ->values();
    }
}
