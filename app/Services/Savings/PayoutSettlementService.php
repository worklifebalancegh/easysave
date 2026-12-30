<?php

namespace App\Services\Savings;

use App\Enums\{PayoutDisbursementStatus as DS, SavingsPayoutPostingType as PT, SavingsPayoutStatus as PS};
use App\Models\{User, CustomerProfile, CustomerPayoutAccount, SavingsChallenge, SavingsChallengeMaturity, SavingsPayoutRequest, LedgerAccount, LedgerTransaction, LedgerEntry, SavingsPayoutPosting, SavingsPayoutEvent, ExternalFinancialAccount};
use App\Services\Finance\{FinancialOperationLock, LedgerJournalSealService, PayoutReservationJournalIntegrityService, PayoutSettlementJournalIntegrityService, FinancialAuditService, CustomerLiabilityService};
use App\Support\Money;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class PayoutSettlementService
{
    public function __construct(
        private readonly LedgerJournalSealService $seals,
        private readonly PayoutReservationJournalIntegrityService $reservations,
        private readonly PayoutSettlementJournalIntegrityService $settlements,
        private readonly FinancialAuditService $audit,
        private readonly CustomerLiabilityService $liability,
    ) {}

    public function settle(User $actor, SavingsPayoutRequest $payout, string $reference, string $amount, string $notes): SavingsPayoutPosting
    {
        abort_unless(app()->environment('local','testing') && config('payouts.financial_processing_enabled',false)
            && config('payouts.settlement_enabled',false),503,'Test settlement is disabled.');
        abort_unless(in_array(DB::getDriverName(),['mysql','mariadb'],true),503);
        $this->officer($actor);
        $notes = trim($notes);
        $this->require(mb_strlen($notes) >= 20 && mb_strlen($notes) <= 1000,'Independent verification notes are required.');
        $this->require(preg_match('/^\d{1,13}\.\d{2}$/D',$amount) === 1,'Enter the verified amount to two decimal places.');
        if (DB::transactionLevel() !== 0) throw new RuntimeException('Settlement requires a fresh transaction.');

        return DB::transaction(function () use ($actor,$payout,$reference,$amount,$notes) {
            app(FinancialOperationLock::class)->acquire(FinancialOperationLock::PAYOUT_INTEGRITY);
            User::query()->lockForUpdate()->findOrFail($payout->user_id);
            CustomerProfile::query()->where('user_id',$payout->user_id)->lockForUpdate()->firstOrFail();
            SavingsChallenge::query()->lockForUpdate()->findOrFail($payout->savings_challenge_id);
            CustomerPayoutAccount::query()->lockForUpdate()->findOrFail($payout->customer_payout_account_id);
            SavingsChallengeMaturity::query()->where('savings_challenge_id',$payout->savings_challenge_id)->lockForUpdate()->firstOrFail();
            $payout = SavingsPayoutRequest::query()->lockForUpdate()->findOrFail($payout->id);
            $actor = User::query()->findOrFail($actor->id);
            $this->officer($actor);
            $this->require($payout->status === PS::Processing && $payout->active_slot === 1
                && !$payout->settled_at && !$payout->settlementPosting()->exists() && !$payout->reservationReversalPosting()->exists(),
                'Only an unsettled processing payout may be settled.');
            $reservation = $payout->reservationPosting()->firstOrFail();
            $rj = $reservation->ledgerTransaction;
            $this->seals->assertSealValid($rj);
            $this->reservations->assertPosted($rj);
            $d = $payout->disbursements()->lockForUpdate()->sole();
            $this->require($d->status === DS::TransferRecorded && $d->active_slot === 1
                && $d->recorded_by && $d->recorded_at && $d->transferred_at && $d->external_reference
                && (int) $d->prepared_by === (int) $d->recorded_by
                && !$d->verified_at && !$d->verified_by && !$d->settled_at
                && $d->currency === 'GHS' && $payout->currency === 'GHS'
                && Money::toPesewas($amount) === Money::toPesewas($d->amount)
                && $d->amount === $payout->net_amount
                && hash_equals($d->external_reference,strtoupper(trim($reference))),
                'Recorded reference, amount or instruction state does not match.');
            abort_if(in_array((int) $actor->id,[(int) $payout->user_id,(int) $payout->assigned_to,(int) $payout->reviewed_by,
                (int) $payout->authorized_by,(int) $reservation->posted_by,(int) $d->prepared_by,(int) $d->recorded_by],true),
                403,'A separate settlement officer is required.');
            $this->require($this->liability->balance((int) $payout->user_id,(int) $payout->savings_challenge_id) === '0.00',
                'Customer liability does not match reservation.');
            // After the simulated transfer is recorded, use the immutable instruction, not a new destination.
            $this->require($d->destination_account_snapshot === $payout->payout_account_snapshot,'Destination snapshot mismatch.');
            $source = ExternalFinancialAccount::query()->lockForUpdate()->findOrFail($d->source_account_id);
            $sourceSnapshot = $d->source_account_snapshot ?? [];
            $this->require((int) ($sourceSnapshot['id'] ?? 0) === (int) $d->source_account_id
                && (int) ($sourceSnapshot['ledger_account_id'] ?? 0) === (int) $d->source_ledger_account_id
                && (int) $source->ledger_account_id === (int) $d->source_ledger_account_id
                && ($sourceSnapshot['currency'] ?? null) === 'GHS' && $source->currency === 'GHS'
                && ($sourceSnapshot['identifier_hash'] ?? null) === $source->account_identifier_hash,
                'Original source account mapping changed.');
            $path = $d->evidence_path;
            $this->require(is_string($path) && str_starts_with($path,'payout-evidence/'.$d->reference.'/')
                && !str_contains($path,'..') && is_string($d->evidence_sha256)
                && preg_match('/^[a-f0-9]{64}$/D',$d->evidence_sha256) === 1 && Storage::disk('local')->exists($path),
                'Recorded evidence is missing or invalid.');
            $contents = Storage::disk('local')->get($path);
            $this->require(is_string($contents) && strlen($contents) > 0 && strlen($contents) <= 10*1024*1024
                && hash_equals($d->evidence_sha256,hash('sha256',$contents)),'Recorded evidence integrity failure.');
            $this->require(config('payouts.ledger_accounts.withdrawals_payable') === '2003','Payable mapping mismatch.');
            $gls = LedgerAccount::query()->where(fn($q) => $q->where('code','2003')->orWhere('id',$d->source_ledger_account_id))
                ->orderBy('id')->lockForUpdate()->get();
            $payable = $gls->firstWhere('code','2003');
            $cash = $gls->firstWhere('id',$d->source_ledger_account_id);
            $this->require($payable && $cash && $payable->type === 'liability' && $payable->currency === 'GHS'
                && $cash->type === 'asset' && $cash->currency === 'GHS','Invalid settlement ledger accounts.');
            // Internal ledger sufficiency only; does not prove external cash availability.
            $this->require(bccomp($this->glBalance($payable->id,'credit'),$payout->net_amount,2) >= 0
                && bccomp($this->glBalance($cash->id,'debit'),$payout->net_amount,2) >= 0,'Insufficient internal payable or source asset balance.');
            $key = PayoutSettlementJournalIntegrityService::eventKey((int) $payout->id);
            $this->require(!LedgerTransaction::query()->where('event_key',$key)->exists(),'Settlement journal already exists.');
            $at = now()->startOfSecond();
            $journal = new LedgerTransaction();
            $journal->forceFill(['event_key'=>$key,'payment_id'=>null,'transaction_type'=>'payout_settlement',
                'reversal_of_id'=>null,'description'=>'Test payout settlement: '.$payout->reference,'posted_by'=>$actor->id,'posted_at'=>$at,
                'metadata'=>['payout_id'=>(int)$payout->id,'disbursement_id'=>(int)$d->id,
                    'reservation_journal_id'=>(int)$rj->id,'source_account_id'=>(int)$d->source_account_id,
                    'evidence_sha256'=>$d->evidence_sha256,'simulation'=>true]])->save();
            foreach ([[$payable->id,'debit'],[$cash->id,'credit']] as [$accountId,$side]) {
                (new LedgerEntry())->forceFill(['ledger_transaction_id'=>$journal->id,'ledger_account_id'=>$accountId,
                    'side'=>$side,'amount'=>$payout->net_amount])->save();
            }
            // The customer debit occurred at reservation. No second customer ledger entry.
            $this->seals->seal($journal,(int) $actor->id);
            $this->seals->assertSealValid($journal);
            $posting = new SavingsPayoutPosting();
            $posting->forceFill(['savings_payout_request_id'=>$payout->id,'ledger_transaction_id'=>$journal->id,
                'posting_type'=>PT::Settlement,'currency'=>'GHS','amount'=>$payout->net_amount,'posted_by'=>$actor->id,'posted_at'=>$at])->save();
            $d->forceFill(['status'=>DS::Settled,'verified_by'=>$actor->id,'verified_at'=>$at,
                'verification_notes'=>$notes,'settled_at'=>$at])->save();
            $payout->forceFill(['status'=>PS::Settled,'settled_at'=>$at])->save();
            $this->settlements->assertPosted($journal);
            $this->reservations->assertPosted($rj);
            $meta = ['disbursement_id'=>$d->id,'journal_id'=>$journal->id,'posting_id'=>$posting->id,'amount'=>$posting->amount,
                'currency'=>'GHS','simulation'=>true];
            (new SavingsPayoutEvent())->forceFill(['savings_payout_request_id'=>$payout->id,'actor_id'=>$actor->id,
                'event'=>'payout.test_settled','previous_status'=>'processing','new_status'=>'settled','metadata'=>$meta,'occurred_at'=>$at])->save();
            $this->audit->record($actor,'payout.test_settled','savings_payout_request',(int)$payout->id,$meta);
            return $posting;
        });
    }

    private function glBalance(int $accountId, string $normal): string
    {
        $balance = '0.00';
        foreach (LedgerEntry::query()->where('ledger_account_id',$accountId)->orderBy('id')->cursor() as $entry) {
            $balance = $entry->side === $normal ? bcadd($balance,$entry->amount,2) : bcsub($balance,$entry->amount,2);
        }
        return $balance;
    }

    private function officer(User $actor): void
    {
        abort_unless($actor->is_active && $actor->hasVerifiedEmail() && !$actor->must_change_password && !$actor->hasRole('customer')
            && $actor->hasPermissionTo('savings-payouts.view') && $actor->hasPermissionTo('savings-payouts.settle'),403);
    }

    private function require(bool $valid, string $message): void
    {
        if (!$valid) throw ValidationException::withMessages(['payout'=>$message]);
    }
}
