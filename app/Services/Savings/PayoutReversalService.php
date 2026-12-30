<?php

namespace App\Services\Savings;

use App\Enums\{PayoutDisbursementStatus as DS,SavingsPayoutPostingType as PT,SavingsPayoutStatus as PS};
use App\Models\{User,CustomerProfile,CustomerPayoutAccount,SavingsChallenge,SavingsChallengeMaturity,SavingsPayoutRequest,LedgerAccount,LedgerTransaction,LedgerEntry,CustomerLedgerEntry,SavingsPayoutPosting,SavingsPayoutEvent,PayoutDisbursement};
use App\Services\Finance\{FinancialOperationLock,LedgerJournalSealService,PayoutReservationJournalIntegrityService,PayoutReversalJournalIntegrityService,FinancialAuditService,CustomerLiabilityService};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB,Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class PayoutReversalService
{
    public function __construct(
        private readonly LedgerJournalSealService $seals,
        private readonly PayoutReservationJournalIntegrityService $reservations,
        private readonly PayoutReversalJournalIntegrityService $reversals,
        private readonly FinancialAuditService $audit,
        private readonly CustomerLiabilityService $liability,
    ) {}

    public function reverse(User $actor,SavingsPayoutRequest $payout,string $reference,string $notes,UploadedFile $proof): SavingsPayoutPosting
    {
        abort_unless(app()->environment('local','testing') && config('payouts.financial_processing_enabled')
            && config('payouts.settlement_enabled'),503,'Test reversal is disabled.');
        abort_unless(in_array(DB::getDriverName(),['mysql','mariadb'],true),503);
        $this->officer($actor);
        $reference = strtoupper(trim($reference)); $notes=trim($notes);
        $this->require(preg_match('/^[A-Z0-9][A-Z0-9._\/-]{2,190}$/D',$reference) === 1
            && mb_strlen($notes) >= 20 && mb_strlen($notes) <= 1000,'Independent no-transfer reference and notes are required.');
        $mime=$proof->getMimeType();
        $this->require($proof->isValid() && in_array($mime,['application/pdf','image/jpeg','image/png'],true)
            && $proof->getSize()>0 && $proof->getSize()<=10*1024*1024,'Invalid no-transfer evidence file.');
        if (DB::transactionLevel() !== 0) throw new RuntimeException('A fresh reversal transaction is required.');
        return DB::transaction(function () use ($actor,$payout,$reference,$notes,$proof,$mime) {
            app(FinancialOperationLock::class)->acquire(FinancialOperationLock::PAYOUT_INTEGRITY);
            User::query()->lockForUpdate()->findOrFail($payout->user_id);
            CustomerProfile::query()->where('user_id',$payout->user_id)->lockForUpdate()->firstOrFail();
            SavingsChallenge::query()->lockForUpdate()->findOrFail($payout->savings_challenge_id);
            CustomerPayoutAccount::query()->lockForUpdate()->findOrFail($payout->customer_payout_account_id);
            SavingsChallengeMaturity::query()->where('savings_challenge_id',$payout->savings_challenge_id)->lockForUpdate()->firstOrFail();
            $payout=SavingsPayoutRequest::query()->lockForUpdate()->findOrFail($payout->id);
            $actor=User::query()->findOrFail($actor->id);
            $this->officer($actor);
            $this->require(in_array($payout->status,[PS::Approved,PS::Processing],true) && $payout->active_slot === 1
                && !$payout->settled_at && !$payout->settlementPosting()->exists() && !$payout->reservationReversalPosting()->exists(),
                'Only a reserved, unsettled payout may be reversed.');
            $reservation=$payout->reservationPosting()->firstOrFail();
            $rj=$reservation->ledgerTransaction;
            $this->seals->assertSealValid($rj);
            $this->reservations->assertPosted($rj);
            $instructions=$payout->disbursements()->lockForUpdate()->get();
            $d=$instructions->first();
            $case='reserved_only';
            if ($payout->status === PS::Approved) {
                $this->require($instructions->isEmpty(),'Reserved-only payout has an instruction.');
            } else {
                $this->require($instructions->count()===1 && $d->active_slot===1
                    && in_array($d->status,[DS::Prepared,DS::Uncertain],true)
                    && PayoutReversalJournalIntegrityService::noRecordedTransfer($d)
                    && !$d->verified_by && !$d->verified_at,'Hold an in-progress instruction first. Recorded transfers cannot be reversed.');
                $case=$d->status===DS::Prepared?'prepared':'held_no_recorded_transfer';
            }
            abort_if(in_array((int)$actor->id,[(int)$payout->user_id,(int)$payout->assigned_to,(int)$payout->reviewed_by,
                (int)$payout->authorized_by,(int)$reservation->posted_by,(int)$d?->prepared_by,(int)$d?->recorded_by],true),
                403,'Independent reversal officer required.');
            $this->require($this->liability->balance((int)$payout->user_id,(int)$payout->savings_challenge_id)==='0.00',
                'Customer balance does not match reservation.');
            $accounts=LedgerAccount::query()->whereIn('code',['2001','2003'])->orderBy('id')->lockForUpdate()->get()->keyBy('code');
            foreach (['2001','2003'] as $code) {
                $a=$accounts->get($code);
                $this->require($a && $a->type==='liability' && $a->currency==='GHS','Invalid reversal ledger mapping.');
            }
            $balance='0.00';
            foreach (LedgerEntry::query()->where('ledger_account_id',$accounts['2003']->id)->orderBy('id')->cursor() as $line) {
                $balance=$line->side==='credit'?bcadd($balance,$line->amount,2):bcsub($balance,$line->amount,2);
            }
            $this->require(bccomp($balance,$payout->net_amount,2)>=0,'Insufficient internal payable balance.');
            $key=PayoutReversalJournalIntegrityService::eventKey((int)$payout->id);
            $this->require(!LedgerTransaction::query()->where('event_key',$key)->orWhere('reversal_of_id',$rj->id)->exists(),'Reversal journal already exists.');
            $hash=hash_file('sha256',$proof->getRealPath());
            $this->require(is_string($hash)
                && !PayoutDisbursement::query()->where('evidence_sha256',$hash)->exists()
                && !LedgerTransaction::query()->where('transaction_type','payout_reservation_reversal')
                    ->where(fn($q)=>$q->where('metadata->proof_sha256',$hash)->orWhere('metadata->proof_reference',$reference))->exists(),
                'No-transfer evidence or reference has already been used.');
            $ext=match($mime){'application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png'};
            $path=Storage::disk('local')->putFileAs('payout-reversal-evidence/'.$payout->id,$proof,Str::uuid().'.'.$ext);
            $contents=$path?Storage::disk('local')->get($path):null;
            if (!is_string($contents) || !hash_equals($hash,hash('sha256',$contents))) throw new RuntimeException('Evidence storage verification failed.');
            $at=now()->startOfSecond();
            $previous=$payout->status;
            $journal=new LedgerTransaction();
            $journal->forceFill(['event_key'=>$key,'payment_id'=>null,'transaction_type'=>'payout_reservation_reversal',
                'reversal_of_id'=>$rj->id,'description'=>'Test reservation reversal: '.$payout->reference,'posted_by'=>$actor->id,'posted_at'=>$at,
                'metadata'=>['payout_id'=>(int)$payout->id,'reservation_journal_id'=>(int)$rj->id,'disbursement_id'=>$d?(int)$d->id:null,
                    'proof_case'=>$case,'proof_reference'=>$reference,'proof_path'=>$path,'proof_sha256'=>$hash,
                    'notes'=>$notes,'simulation'=>true,'no_transfer_confirmed'=>true]])->save();
            (new LedgerEntry())->forceFill(['ledger_transaction_id'=>$journal->id,'ledger_account_id'=>$accounts['2003']->id,
                'side'=>'debit','amount'=>$payout->net_amount])->save();
            $credit=new LedgerEntry();
            $credit->forceFill(['ledger_transaction_id'=>$journal->id,'ledger_account_id'=>$accounts['2001']->id,
                'side'=>'credit','amount'=>$payout->net_amount])->save();
            (new CustomerLedgerEntry())->forceFill(['ledger_transaction_id'=>$journal->id,'ledger_entry_id'=>$credit->id,
                'user_id'=>$payout->user_id,'savings_challenge_id'=>$payout->savings_challenge_id,
                'entry_type'=>'payout_reservation_reversal','side'=>'credit','amount'=>$payout->net_amount,'posted_at'=>$at])->save();
            $this->seals->seal($journal,(int)$actor->id);
            $this->seals->assertSealValid($journal);
            $posting=new SavingsPayoutPosting();
            $posting->forceFill(['savings_payout_request_id'=>$payout->id,'ledger_transaction_id'=>$journal->id,
                'posting_type'=>PT::ReservationReversal,'currency'=>'GHS','amount'=>$payout->net_amount,'posted_by'=>$actor->id,'posted_at'=>$at])->save();
            if ($d) {
                $d->forceFill(['status'=>$case==='prepared'?DS::Cancelled:DS::Failed,'active_slot'=>null,'verified_by'=>$actor->id,
                    'verified_at'=>$at,'verification_notes'=>$notes])->save();
            }
            $payout->forceFill(['status'=>PS::Failed,'active_slot'=>null,'exception_code'=>'reservation_reversed'])->save();
            $this->require(bccomp($this->liability->balance((int)$payout->user_id,(int)$payout->savings_challenge_id),$payout->net_amount,2)===0,
                'Restored customer balance does not match original amount.');
            $this->reversals->assertPosted($journal);
            $this->reservations->assertPosted($rj);
            $meta=['journal_id'=>$journal->id,'posting_id'=>$posting->id,'proof_reference'=>$reference,'proof_case'=>$case,'amount'=>$posting->amount,
                'currency'=>'GHS','simulation'=>true];
            (new SavingsPayoutEvent())->forceFill(['savings_payout_request_id'=>$payout->id,'actor_id'=>$actor->id,'event'=>'payout.reservation_reversed',
                'previous_status'=>$previous->value,'new_status'=>'failed','metadata'=>$meta,'occurred_at'=>$at])->save();
            $this->audit->record($actor,'payout.reservation_reversed','savings_payout_request',(int)$payout->id,$meta);
            return $posting;
        });
    }

    private function officer(User $actor): void
    {
        abort_unless($actor->is_active && $actor->hasVerifiedEmail() && !$actor->must_change_password && !$actor->hasRole('customer')
            && $actor->hasPermissionTo('savings-payouts.view') && $actor->hasPermissionTo('savings-payouts.settle'),403);
    }
    private function require(bool $ok,string $message): void { if (!$ok) throw ValidationException::withMessages(['payout'=>$message]); }
}
