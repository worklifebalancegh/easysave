<?php

namespace App\Services\Finance;

use App\Enums\{PayoutDisbursementStatus as DS, SavingsPayoutPostingType as PT, SavingsPayoutStatus as PS};
use App\Models\{LedgerTransaction,SavingsPayoutRequest,PayoutDisbursement};
use RuntimeException;

final class PayoutReversalJournalIntegrityService
{
    public static function eventKey(int $id): string { return 'savings-payout:'.$id.':reservation-reversal'; }

    public static function noRecordedTransfer(PayoutDisbursement $d): bool
    {
        return $d->recorded_by === null && $d->recorded_at === null && $d->transferred_at === null
            && $d->external_reference === null && $d->evidence_path === null && $d->evidence_sha256 === null
            && $d->settled_at === null;
    }

    public function assertValid(LedgerTransaction $journal): SavingsPayoutRequest
    {
        $journal->refresh()->load(['entries.account','customerEntries','contributionAttribution']);
        $this->require($journal->transaction_type === 'payout_reservation_reversal' && $journal->payment_id === null
            && $journal->reversal_of_id && $journal->posted_by && preg_match('/^savings-payout:([1-9][0-9]*):reservation-reversal$/D',$journal->event_key,$matches) === 1,
            'Invalid reversal journal identity.');
        $p = SavingsPayoutRequest::query()->findOrFail((int)$matches[1]);
        $rp = $p->reservationPosting()->firstOrFail();
        $rj = $rp->ledgerTransaction;
        $m = $journal->metadata ?? [];
        $this->require(in_array($p->status,[PS::Approved,PS::Processing,PS::Failed],true)
            && ($p->status === PS::Failed ? $p->active_slot === null : $p->active_slot === 1)
            && $p->type === 'maturity' && $p->currency === 'GHS' && $p->net_amount === $p->gross_amount
            && bccomp($p->deduction_amount,'0.00',2) === 0 && bccomp($p->net_amount,'0.00',2) > 0
            && !$p->settled_at && !$p->settlementPosting()->exists()
            && (int)$journal->reversal_of_id === (int)$rj->id && $rj->transaction_type === 'payout_reservation'
            && (int)$rj->seal()->firstOrFail()->hash_version === 2 && $journal->posted_at >= $rj->posted_at
            && $rp->amount === $p->net_amount && $rp->currency === 'GHS'
            && !in_array((int)$journal->posted_by,[(int)$p->user_id,(int)$p->assigned_to,(int)$p->reviewed_by,(int)$p->authorized_by,(int)$rp->posted_by],true)
            && (int)($m['payout_id'] ?? 0) === (int)$p->id && (int)($m['reservation_journal_id'] ?? 0) === (int)$rj->id
            && ($m['simulation'] ?? null) === true && ($m['no_transfer_confirmed'] ?? null) === true
            && is_string($m['proof_reference'] ?? null) && preg_match('/^[A-Z0-9][A-Z0-9._\/-]{2,190}$/D',$m['proof_reference']) === 1
            && is_string($m['proof_sha256'] ?? null) && preg_match('/^[a-f0-9]{64}$/D',$m['proof_sha256']) === 1
            && is_string($m['proof_path'] ?? null) && str_starts_with($m['proof_path'],'payout-reversal-evidence/'.$p->id.'/')
            && !str_contains($m['proof_path'],'..')
            && is_string($m['notes'] ?? null) && mb_strlen(trim($m['notes'])) >= 20,
            'Reversal evidence, amount or officer is invalid.');
        $instructions = $p->disbursements()->get();
        $case = $m['proof_case'] ?? null;
        if ($case === 'reserved_only') {
            $this->require($instructions->isEmpty() && ($m['disbursement_id'] ?? null) === null
                && in_array($p->status,[PS::Approved,PS::Failed],true),'Unexpected disbursement on reserved-only reversal.');
        } else {
            $this->require(in_array($case,['prepared','held_no_recorded_transfer'],true) && $instructions->count() === 1
                && in_array($p->status,[PS::Processing,PS::Failed],true),'Invalid reversal case.');
            $d = $instructions->first();
            $expected = $case === 'prepared' ? DS::Prepared : DS::Uncertain;
            $terminal = $case === 'prepared' ? DS::Cancelled : DS::Failed;
            $this->require((int)($m['disbursement_id'] ?? 0) === (int)$d->id && self::noRecordedTransfer($d)
                && $d->amount === $p->net_amount && $d->currency === 'GHS'
                && (int)$journal->posted_by !== (int)$d->prepared_by
                && ($p->status === PS::Failed
                    ? ($d->status === $terminal && $d->active_slot === null && (int)$d->verified_by === (int)$journal->posted_by
                        && $d->verified_at && $d->verified_at->equalTo($journal->posted_at))
                    : ($d->status === $expected && $d->active_slot === 1 && !$d->verified_at && !$d->verified_by)),
                'Reversal instruction state or independent evidence invalid.');
        }
        $this->require($journal->entries->count() === 2 && $journal->customerEntries->count() === 1
            && $journal->contributionAttribution === null,'Invalid reversal journal line counts.');
        $debits = $journal->entries->where('side','debit');
        $credits = $journal->entries->where('side','credit');
        $this->require($debits->count() === 1 && $credits->count() === 1,'Invalid reversal sides.');
        $debit = $debits->first(); $credit = $credits->first(); $ce = $journal->customerEntries->first();
        $this->require($debit->account?->code === '2003' && $credit->account?->code === '2001'
            && $debit->account?->type === 'liability' && $credit->account?->type === 'liability'
            && $debit->account?->currency === 'GHS' && $credit->account?->currency === 'GHS'
            && $debit->amount === $p->net_amount && $credit->amount === $p->net_amount
            && (int)$ce->ledger_entry_id === (int)$credit->id && (int)$ce->ledger_transaction_id === (int)$journal->id
            && (int)$ce->user_id === (int)$p->user_id && (int)$ce->savings_challenge_id === (int)$p->savings_challenge_id
            && $ce->entry_type === 'payout_reservation_reversal' && $ce->side === 'credit'
            && $ce->amount === $p->net_amount && $ce->posted_at->equalTo($journal->posted_at),'Invalid reversal accounting.');
        return $p;
    }

    public function assertPosted(LedgerTransaction $journal): void
    {
        $p=$this->assertValid($journal);
        $posting=$p->reservationReversalPosting()->firstOrFail();
        $this->require($p->status === PS::Failed && $p->active_slot === null && $p->exception_code === 'reservation_reversed'
            && $posting->posting_type === PT::ReservationReversal && (int)$posting->ledger_transaction_id === (int)$journal->id
            && (int)$posting->posted_by === (int)$journal->posted_by && $posting->amount === $p->net_amount
            && $posting->currency === 'GHS' && $posting->posted_at->equalTo($journal->posted_at),'Incomplete reversal linkage.');
    }

    private function require(bool $ok,string $message): void { if (!$ok) throw new RuntimeException($message); }
}
