<?php

namespace App\Services\Finance;

use App\Enums\{PayoutDisbursementStatus as DS, SavingsPayoutPostingType as PT, SavingsPayoutStatus as PS};
use App\Models\{LedgerTransaction, PayoutDisbursement, SavingsPayoutRequest};
use RuntimeException;

final class PayoutSettlementJournalIntegrityService
{
    public static function eventKey(int $payoutId): string
    {
        return 'savings-payout:'.$payoutId.':settlement';
    }

    public function assertValid(LedgerTransaction $journal): SavingsPayoutRequest
    {
        $journal->refresh()->load(['entries.account','customerEntries','contributionAttribution']);
        $this->require($journal->transaction_type === 'payout_settlement' && $journal->payment_id === null
            && $journal->reversal_of_id === null && $journal->posted_by !== null
            && preg_match('/^savings-payout:([1-9][0-9]*):settlement$/D',$journal->event_key,$matches) === 1,
            'Invalid settlement journal identity.');
        $payout = SavingsPayoutRequest::query()->findOrFail((int) $matches[1]);
        $d = $payout->disbursements()->sole();
        $reservation = $payout->reservationPosting()->firstOrFail();
        $rj = $reservation->ledgerTransaction;
        $meta = $journal->metadata ?? [];
        $this->require(in_array($payout->status,[PS::Processing,PS::Settled],true)
            && $payout->active_slot === 1 && $payout->type === 'maturity'
            && $payout->currency === 'GHS' && $payout->net_amount === $payout->gross_amount
            && bccomp($payout->deduction_amount,'0.00',2) === 0 && bccomp($payout->net_amount,'0.00',2) > 0
            && $d->active_slot === 1 && in_array($d->status,[DS::TransferRecorded,DS::Settled],true)
            && $d->amount === $payout->net_amount && $d->currency === 'GHS'
            && $d->recorded_at && $d->recorded_by && $d->prepared_by && $d->transferred_at && $d->external_reference
            && $d->evidence_path && is_string($d->evidence_sha256) && preg_match('/^[a-f0-9]{64}$/D',$d->evidence_sha256) === 1
            && (int) $d->recorded_by === (int) $d->prepared_by
            && $journal->posted_at >= $d->recorded_at
            && $reservation->amount === $payout->net_amount && $reservation->currency === 'GHS'
            && $rj->transaction_type === 'payout_reservation'
            && (int) $rj->seal()->firstOrFail()->hash_version === 2
            && !in_array((int) $journal->posted_by,[(int) $payout->user_id,(int) $payout->assigned_to,(int) $payout->reviewed_by,
                (int) $payout->authorized_by,(int) $reservation->posted_by,(int) $d->prepared_by,(int) $d->recorded_by],true)
            && (int) ($meta['payout_id'] ?? 0) === (int) $payout->id
            && (int) ($meta['disbursement_id'] ?? 0) === (int) $d->id
            && (int) ($meta['reservation_journal_id'] ?? 0) === (int) $rj->id
            && (int) ($meta['source_account_id'] ?? 0) === (int) $d->source_account_id
            && ($meta['evidence_sha256'] ?? null) === $d->evidence_sha256
            && ($meta['simulation'] ?? null) === true,
            'Settlement evidence or officer linkage mismatch.');
        $this->require($journal->entries->count() === 2 && $journal->customerEntries->isEmpty()
            && $journal->contributionAttribution === null, 'Settlement must have exactly two GL entries and no customer entry.');
        $debits = $journal->entries->where('side','debit');
        $credits = $journal->entries->where('side','credit');
        $this->require($debits->count() === 1 && $credits->count() === 1, 'Invalid settlement ledger sides.');
        $debit = $debits->first(); $credit = $credits->first();
        $this->require($debit->account?->code === '2003' && $debit->account?->type === 'liability'
            && $debit->account?->currency === 'GHS'
            && (int) $credit->ledger_account_id === (int) $d->source_ledger_account_id
            && $credit->account?->type === 'asset' && $credit->account?->currency === 'GHS'
            && $debit->amount === $payout->net_amount && $credit->amount === $payout->net_amount,
            'Invalid settlement GL mapping or amounts.');
        return $payout;
    }

    public function assertPosted(LedgerTransaction $journal): void
    {
        $payout = $this->assertValid($journal);
        $posting = $payout->settlementPosting()->firstOrFail();
        $d = $payout->disbursements()->sole();
        $this->require($payout->status === PS::Settled && $d->status === DS::Settled
            && $d->verified_at && $d->settled_at && $payout->settled_at
            && $d->verified_at->equalTo($d->settled_at) && $payout->settled_at->equalTo($d->settled_at)
            && $d->settled_at->equalTo($journal->posted_at)
            && (int) $d->verified_by === (int) $journal->posted_by
            && $posting->posting_type === PT::Settlement && (int) $posting->ledger_transaction_id === (int) $journal->id
            && (int) $posting->posted_by === (int) $journal->posted_by
            && $posting->amount === $payout->net_amount && $posting->currency === 'GHS'
            && $posting->posted_at->equalTo($journal->posted_at)
            && !$payout->reservationReversalPosting()->exists(), 'Incomplete settlement posting linkage.');
    }

    private function require(bool $valid, string $message): void
    {
        if (!$valid) throw new RuntimeException($message);
    }
}
