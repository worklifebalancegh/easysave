<?php

namespace App\Services\Finance;

use App\Enums\SavingsPayoutPostingType;
use App\Enums\SavingsPayoutStatus;
use App\Models\LedgerTransaction;
use App\Models\SavingsPayoutRequest;
use App\Services\Savings\PayoutAuthorizationEvidence;
use App\Support\Money;
use RuntimeException;

final class PayoutReservationJournalIntegrityService
{
    public static function eventKey(int $payoutId): string
    {
        return 'savings-payout:'.$payoutId.':reservation';
    }

    public function assertValid(LedgerTransaction $journal): SavingsPayoutRequest
    {
        $journal->refresh();
        $journal->load(['entries.account', 'customerEntries', 'contributionAttribution']);

        $this->require($journal->transaction_type === 'payout_reservation'
            && $journal->payment_id === null && $journal->reversal_of_id === null
            && $journal->posted_by !== null
            && preg_match('/^savings-payout:([1-9][0-9]*):reservation$/D', $journal->event_key, $matches) === 1,
            'Invalid reservation journal identity.');

        $payout = SavingsPayoutRequest::query()->findOrFail((int) $matches[1]);
        $this->require($journal->event_key === self::eventKey((int) $payout->id)
            && in_array($payout->status, [SavingsPayoutStatus::Authorized, SavingsPayoutStatus::Approved, SavingsPayoutStatus::Processing, SavingsPayoutStatus::Settled, SavingsPayoutStatus::Failed], true)
            && ($payout->status === SavingsPayoutStatus::Failed ? $payout->active_slot === null : $payout->active_slot === 1)
            && $payout->type === 'maturity' && $payout->currency === 'GHS'
            && $payout->authorized_by && $payout->reviewed_by
            && $payout->admin_authorized_at && $payout->reviewed_at
            && (int) $payout->review_round > 0
            && (int) $payout->reviewed_by === (int) $payout->assigned_to
            && (int) $payout->reviewed_by !== (int) $payout->authorized_by
            && !in_array((int) $journal->posted_by, [(int) $payout->user_id, (int) $payout->assigned_to, (int) $payout->reviewed_by, (int) $payout->authorized_by], true),
            'Invalid reservation payout identity or officer.');

        $amount = Money::toPesewas((string) $payout->net_amount);
        $this->require($amount > 0 && $amount === Money::toPesewas((string) $payout->gross_amount)
            && Money::toPesewas((string) $payout->deduction_amount) === 0,
            'Invalid reservation amount.');

        $meta = $journal->metadata ?? [];
        $this->require((int) ($meta['payout_id'] ?? 0) === (int) $payout->id
            && (int) ($meta['review_round'] ?? 0) === (int) $payout->review_round,
            'Reservation review round mismatch.');

        foreach (['recommend_approval' => $payout->reviewed_by, 'authorize' => $payout->authorized_by] as $decision => $officer) {
            $review = $payout->reviews()->where('review_round', $payout->review_round)
                ->where('decision', $decision)->sole();
            $this->require((int) $review->officer_id === (int) $officer
                && PayoutAuthorizationEvidence::matches($review->assessment_snapshot, $meta),
                'Reservation review fingerprint mismatch.');
        }

        $this->require($journal->entries->count() === 2 && $journal->customerEntries->count() === 1
            && $journal->contributionAttribution === null, 'Invalid reservation journal line counts.');
        $debits = $journal->entries->where('side', 'debit');
        $credits = $journal->entries->where('side', 'credit');
        $this->require($debits->count() === 1 && $credits->count() === 1, 'Invalid reservation sides.');

        $debit = $debits->first();
        $credit = $credits->first();
        $this->require($debit->account?->code === '2001' && $credit->account?->code === '2003'
            && $debit->account?->type === 'liability' && $credit->account?->type === 'liability'
            && $debit->account?->currency === 'GHS' && $credit->account?->currency === 'GHS'
            && Money::toPesewas((string) $debit->amount) === $amount
            && Money::toPesewas((string) $credit->amount) === $amount,
            'Invalid reservation GL entries.');

        $subledger = $journal->customerEntries->first();
        $this->require((int) $subledger->ledger_entry_id === (int) $debit->id
            && (int) $subledger->ledger_transaction_id === (int) $journal->id
            && (int) $subledger->user_id === (int) $payout->user_id
            && (int) $subledger->savings_challenge_id === (int) $payout->savings_challenge_id
            && $subledger->entry_type === 'payout_reservation' && $subledger->side === 'debit'
            && Money::toPesewas((string) $subledger->amount) === $amount
            && $subledger->posted_at->equalTo($journal->posted_at),
            'Invalid reservation customer ledger debit.');

        return $payout;
    }

    // Called after posting is complete, including by daily reconciliation.
    public function assertPosted(LedgerTransaction $journal): void
    {
        $payout = $this->assertValid($journal);
        $posting = $payout->reservationPosting()->firstOrFail();
        $this->require(in_array($payout->status, [SavingsPayoutStatus::Approved, SavingsPayoutStatus::Processing, SavingsPayoutStatus::Settled, SavingsPayoutStatus::Failed], true)
            && $posting->posting_type === SavingsPayoutPostingType::Reservation
            && (int) $posting->ledger_transaction_id === (int) $journal->id
            && (int) $posting->posted_by === (int) $journal->posted_by
            && $posting->currency === 'GHS'
            && bccomp($posting->amount, $payout->net_amount, 2) === 0
            && $posting->posted_at->equalTo($journal->posted_at),
            'Incomplete payout reservation linkage.');

        $instructions = $payout->disbursements()->get();
        if ($payout->status === SavingsPayoutStatus::Failed) {
            $reversal = $payout->reservationReversalPosting()->firstOrFail();
            $this->require($reversal->amount === $payout->net_amount && $reversal->currency === 'GHS'
                && (int) $reversal->ledgerTransaction->reversal_of_id === (int) $journal->id
                && !$payout->settlementPosting()->exists()
                && ($instructions->isEmpty() || ($instructions->count() === 1
                    && $instructions->first()->active_slot === null
                    && in_array($instructions->first()->status->value,['failed','cancelled'],true))),
                'Failed payout lacks a valid reversal linkage.');
            return;
        }
        $this->require(!$payout->reservationReversalPosting()->exists(), 'Orphan reversal posting.');
        if ($payout->status === SavingsPayoutStatus::Approved) {
            $this->require($instructions->isEmpty(), 'Reserved payout has an orphan disbursement instruction.');
        } else {
            $this->require($instructions->count() === 1, 'Processing payout must have exactly one instruction.');
            $d = $instructions->first();
            $this->require($d->active_slot === 1 && $d->currency === $payout->currency
                && bccomp($d->amount, $payout->net_amount, 2) === 0
                && in_array($d->status->value, ($payout->status === SavingsPayoutStatus::Settled ? ['settled'] : ['prepared','in_progress','transfer_recorded','uncertain']), true)
                && !in_array((int) $d->prepared_by, [(int) $payout->user_id,(int) $payout->assigned_to,(int) $payout->reviewed_by,(int) $payout->authorized_by], true),
                'Invalid processing instruction linkage.');
            if ($payout->status === SavingsPayoutStatus::Settled) {
                $settlement = $payout->settlementPosting()->firstOrFail();
                $this->require($d->settled_at !== null && $payout->settled_at !== null
                    && $d->settled_at->equalTo($payout->settled_at)
                    && (int) $settlement->posted_by === (int) $d->verified_by
                    && $settlement->currency === $payout->currency
                    && bccomp($settlement->amount, $payout->net_amount, 2) === 0,
                    'Settled payout must have matching settlement evidence.');
            } else {
                $this->require(!$payout->settlementPosting()->exists(), 'Processing payout has an orphan settlement posting.');
            }
        }
    }

    private function require(bool $valid, string $message): void
    {
        if (!$valid) {
            throw new RuntimeException($message);
        }
    }
}
