<?php

namespace App\Services\Finance;

use App\Enums\ExternalStatementStatus;
use App\Models\ExternalStatementTransaction;
use App\Models\ExternalTransactionMatch;
use App\Models\LedgerEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ExternalTransactionMatchingService
{
    public function matchContribution(
        ExternalStatementTransaction $transaction,
        LedgerEntry $ledgerEntry,
        User $matcher,
        User $verifier,
        string $evidence
    ): ExternalTransactionMatch {
        abort_unless(
            $matcher->can('finance.external-matches.create'),
            403
        );

        abort_unless(
            $verifier->can('finance.external-matches.verify'),
            403
        );

        abort_if(
            $matcher->id === $verifier->id,
            403,
            'Independent matching verification is required.'
        );

        abort_unless(
            mb_strlen(trim($evidence)) >= 20,
            422,
            'Matching evidence is required.'
        );

        return DB::transaction(function () use (
            $transaction,
            $ledgerEntry,
            $matcher,
            $verifier,
            $evidence
        ) {
            $transaction = ExternalStatementTransaction::query()
                ->with(['statement', 'account'])
                ->lockForUpdate()
                ->findOrFail($transaction->id);

            $ledgerEntry = LedgerEntry::query()
                ->lockForUpdate()
                ->findOrFail($ledgerEntry->id);

            abort_unless(
                $transaction->statement->status
                    === ExternalStatementStatus::Verified,
                422,
                'External statement is not verified.'
            );

            abort_unless(
                $transaction->direction->value === 'credit',
                422,
                'Contribution matching requires an external credit.'
            );

            abort_unless(
                $transaction->account->status === 'active'
                && $transaction->currency
                    === $transaction->account->currency
                && (int) $transaction->statement
                    ->external_financial_account_id
                    === (int) $transaction->external_financial_account_id,
                422,
                'External account attribution is invalid.'
            );

            abort_unless(
                (int) $ledgerEntry->ledger_account_id
                    === (int) $transaction->account->ledger_account_id,
                422,
                'GL account does not match the external account.'
            );

            abort_unless(
                $ledgerEntry->side
                    === $transaction->direction->ledgerSide(),
                422,
                'Accounting direction mismatch.'
            );

            abort_unless(
                bccomp(
                    $ledgerEntry->amount,
                    $transaction->amount,
                    2
                ) === 0,
                422,
                'Transaction amount mismatch.'
            );

            $source = DB::table('ledger_transactions as j')
                ->join('payments as p', 'p.id', '=', 'j.payment_id')
                ->join(
                    'payment_reconciliations as r',
                    'r.payment_id',
                    '=',
                    'p.id'
                )
                ->join(
                    'wallet_transactions as w',
                    'w.id',
                    '=',
                    'r.wallet_transaction_id'
                )
                ->where('j.id', $ledgerEntry->ledger_transaction_id)
                ->where('j.transaction_type', 'contribution')
                ->where('p.status', 'approved')
                ->where('w.status', 'consumed')
                ->select([
                    'w.id as wallet_id',
                    'w.provider_transaction_id',
                    'w.payment_destination_id',
                    'w.amount',
                    'w.currency',
                    'p.payment_destination_id as payment_destination_id',
                    'p.amount as payment_amount',
                    'p.currency as payment_currency',
                ])
                ->first();

            abort_unless(
                $source
                && $source->provider_transaction_id
                    === $transaction->provider_transaction_id
                && $transaction->account->payment_destination_id !== null
                && (int) $source->payment_destination_id
                    === (int) $transaction->account->payment_destination_id
                && (int) $source->payment_destination_id
                    === (int) $source->payment_destination_id
                && $source->currency === $transaction->currency
                && $source->payment_currency === $transaction->currency
                && bccomp(
                    (string) $source->amount,
                    $transaction->amount,
                    2
                ) === 0
                && bccomp(
                    (string) $source->payment_amount,
                    $transaction->amount,
                    2
                ) === 0,
                422,
                'External transaction cannot be linked to verified contribution evidence.'
            );

            $alreadyMatched = ExternalTransactionMatch::query()
                ->where(
                    'external_statement_transaction_id',
                    $transaction->id
                )
                ->orWhere('ledger_entry_id', $ledgerEntry->id)
                ->exists();

            abort_if(
                $alreadyMatched,
                422,
                'Transaction or GL entry is already matched.'
            );

            $match = new ExternalTransactionMatch();

            $match->forceFill([
                'external_statement_transaction_id' =>
                    $transaction->id,
                'ledger_entry_id' => $ledgerEntry->id,
                'external_match_proposal_id' => $proposal->id,
                'matched_amount' => $transaction->amount,
                'matched_by' => $matcher->id,
                'verified_by' => $verifier->id,
                'matching_evidence' => $evidence,
                'matched_at' => now(),
                'verified_at' => now(),
            ])->save();

            return $match;

        }, 3);
    }
}
