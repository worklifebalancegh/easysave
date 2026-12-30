<?php

namespace App\Services\Savings;

use App\Enums\{PayoutDisbursementStatus as DS, SavingsPayoutStatus as PS};
use App\Models\{User, CustomerProfile, CustomerPayoutAccount, SavingsChallenge, SavingsChallengeMaturity, SavingsPayoutRequest, PayoutDisbursement, ExternalFinancialAccount, LedgerAccount, LedgerTransaction, SavingsPayoutEvent};
use App\Services\Finance\{FinancialOperationLock, LedgerJournalSealService, PayoutReservationJournalIntegrityService, FinancialAuditService, CustomerLiabilityService};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class PayoutDisbursementService
{
    public function __construct(
        private readonly LedgerJournalSealService $seals,
        private readonly PayoutReservationJournalIntegrityService $integrity,
        private readonly FinancialAuditService $audit,
        private readonly SavingsPayoutRequestService $requests,
        private readonly PayoutFinancialIntegrityService $financial,
        private readonly CustomerLiabilityService $liability,
        private readonly SavingsPayoutEligibilityService $eligibility,
    ) {}

    public function prepare(User $actor, SavingsPayoutRequest $payout, int $sourceId): void
    {
        $this->execute($actor, $payout, function ($actor, $payout, $customer, $profile, $challenge, $account, $maturity, $journal) use ($sourceId) {
            $this->require($payout->status === PS::Approved && !$payout->disbursements()->exists(), 'An unprocessed reserved payout is required.');
            $this->assertDestination($payout, $customer, $profile, $challenge, $account, $maturity, $journal);
            [$source, $gl] = $this->source($sourceId, $account->account_type);
            $d = new PayoutDisbursement();
            $d->forceFill([
                'reference' => 'DIS-'.Str::ulid(),
                'savings_payout_request_id' => $payout->id,
                'source_account_id' => $source->id,
                'source_ledger_account_id' => $gl->id,
                'source_account_snapshot' => $this->sourceSnapshot($source),
                'destination_account_snapshot' => $payout->payout_account_snapshot,
                'currency' => 'GHS', 'amount' => $payout->net_amount,
                'method' => $account->account_type === 'bank' ? 'bank_transfer' : 'mobile_money',
                'status' => DS::Prepared, 'active_slot' => 1,
                'prepared_by' => $actor->id, 'prepared_at' => now(),
            ])->save();
            $payout->forceFill(['status' => PS::Processing])->save();
            $this->integrity->assertPosted($journal);
            $this->event($actor, $payout, $d, 'payout.disbursement_prepared', PS::Approved);
        });
    }

    public function start(User $actor, SavingsPayoutRequest $payout): void
    {
        $this->execute($actor, $payout, function ($actor, $payout, $customer, $profile, $challenge, $account, $maturity, $journal) {
            $d = $this->instruction($payout, $actor, DS::Prepared);
            $this->assertDestination($payout, $customer, $profile, $challenge, $account, $maturity, $journal);
            [$source, $gl] = $this->source((int) $d->source_account_id, $account->account_type);
            $this->require($this->sourceSnapshot($source) === $d->source_account_snapshot
                && (int) $d->source_ledger_account_id === (int) $gl->id, 'Source account has changed. Hold this instruction.');
            $d->forceFill(['status' => DS::InProgress])->save();
            $this->event($actor, $payout, $d, 'payout.disbursement_started');
        });
    }

    public function record(User $actor, SavingsPayoutRequest $payout, string $reference, UploadedFile $file): void
    {
        // File must be private local storage, not the public disk. A failed commit
        // can leave an orphaned upload; no evidence is automatically deleted.
        $reference = strtoupper(trim($reference));
        $this->require(preg_match('/^[A-Z0-9][A-Z0-9._\/-]{2,190}$/D', $reference) === 1, 'Invalid transfer reference.');
        $this->require($file->isValid() && in_array($file->getMimeType(), ['application/pdf','image/jpeg','image/png'], true)
            && $file->getSize() > 0 && $file->getSize() <= 10 * 1024 * 1024, 'Invalid evidence file.');
        $this->execute($actor, $payout, function ($actor, $payout) use ($reference, $file) {
            $d = $this->instruction($payout, $actor, DS::InProgress);
            $hash = hash_file('sha256', $file->getRealPath());
            $this->require(is_string($hash) && !PayoutDisbursement::query()->where('evidence_sha256', $hash)->exists()
                && !PayoutDisbursement::query()->where('source_account_id', $d->source_account_id)->where('external_reference', $reference)->exists()
                && !LedgerTransaction::query()->where('transaction_type','payout_reservation_reversal')->where('metadata->proof_sha256',$hash)->exists(),
                'Transfer reference or evidence has already been used.');
            $ext = match ($file->getMimeType()) { 'application/pdf'=>'pdf', 'image/jpeg'=>'jpg', 'image/png'=>'png' };
            $path = Storage::disk('local')->putFileAs('payout-evidence/'.$d->reference, $file, Str::uuid().'.'.$ext);
            if (!$path || !hash_equals($hash, hash('sha256', Storage::disk('local')->get($path) ?? ''))) {
                throw new RuntimeException('Evidence storage verification failed.');
            }
            // Development simulation only: no provider call. Record the simulated transfer time as now.
            $at = now()->startOfSecond();
            $d->forceFill([
                'status' => DS::TransferRecorded, 'external_reference' => $reference,
                'evidence_path' => $path, 'evidence_sha256' => $hash,
                'transferred_at' => $at, 'recorded_at' => $at, 'recorded_by' => $actor->id,
            ])->save();
            $this->event($actor, $payout, $d, 'payout.disbursement_recorded');
        });
    }

    public function hold(User $actor, SavingsPayoutRequest $payout, string $notes): void
    {
        $this->execute($actor, $payout, function ($actor, $payout) use ($notes) {
            $d = $this->instruction($payout, $actor, DS::Prepared, DS::InProgress, DS::TransferRecorded);
            $this->require(mb_strlen(trim($notes)) >= 10 && mb_strlen($notes) <= 1000, 'Provide an explanation of the uncertain transfer.');
            $d->forceFill(['status' => DS::Uncertain, 'exception_code' => 'transfer_outcome_uncertain', 'exception_reason' => trim($notes)])->save();
            $this->event($actor, $payout, $d, 'payout.disbursement_held');
        });
    }

    private function execute(User $actor, SavingsPayoutRequest $payout, callable $callback): void
    {
        abort_unless(app()->environment('local','testing') && config('payouts.financial_processing_enabled'), 503, 'Only development disbursement simulation is enabled.');
        abort_unless(in_array(DB::getDriverName(), ['mysql','mariadb'], true), 503);
        $this->officer($actor);
        if (DB::transactionLevel() !== 0) throw new RuntimeException('A fresh transaction is required.');
        // No automatic retry: recording writes a file.
        DB::transaction(function () use ($actor, $payout, $callback) {
            app(FinancialOperationLock::class)->acquire(FinancialOperationLock::PAYOUT_INTEGRITY);
            $customer = User::query()->lockForUpdate()->findOrFail($payout->user_id);
            $profile = CustomerProfile::query()->where('user_id', $customer->id)->lockForUpdate()->firstOrFail();
            $challenge = SavingsChallenge::query()->lockForUpdate()->findOrFail($payout->savings_challenge_id);
            $account = CustomerPayoutAccount::query()->lockForUpdate()->findOrFail($payout->customer_payout_account_id);
            $maturity = SavingsChallengeMaturity::query()->where('savings_challenge_id', $challenge->id)->lockForUpdate()->firstOrFail();
            $payout = SavingsPayoutRequest::query()->lockForUpdate()->findOrFail($payout->id);
            $actor = User::query()->findOrFail($actor->id);
            $this->officer($actor);
            abort_if(in_array((int) $actor->id, [(int) $payout->user_id,(int) $payout->assigned_to,(int) $payout->reviewed_by,(int) $payout->authorized_by], true), 403);
            $this->require(in_array($payout->status, [PS::Approved, PS::Processing], true) && $payout->active_slot === 1
                && !$payout->settlementPosting()->exists() && !$payout->reservationReversalPosting()->exists(), 'Reserved payout is not available.');
            $journal = $payout->reservationPosting()->firstOrFail()->ledgerTransaction;
            $this->seals->assertSealValid($journal);
            $this->integrity->assertPosted($journal);
            $callback($actor, $payout, $customer, $profile, $challenge, $account, $maturity, $journal);
        });
    }

    private function assertDestination($payout, $customer, $profile, $challenge, $account, $maturity, $journal): void
    {
        $this->require($customer->is_active && $customer->hasVerifiedEmail() && $customer->hasRole('customer')
            && $customer->account_status === 'approved' && !$customer->must_change_password
            && $profile->kyc_status === 'verified' && !$profile->correctionRequests()->where('status','pending')->exists(),
            'Customer identity or eligibility changed.');
        $this->requests->assertPayoutAccount($customer, $account);
        $snap = $payout->payout_account_snapshot;
        foreach (['account_type','provider_code','account_holder_name','account_identifier','account_fingerprint','currency','branch_name'] as $key) {
            $this->require(($snap[$key] ?? null) === $account->$key, 'Original destination changed.');
        }
        $this->require((int) ($snap['account_id'] ?? 0) === (int) $account->id
            && (int) $maturity->id === (int) $payout->savings_challenge_maturity_id
            && (int) $challenge->user_id === (int) $customer->id
            && $this->liability->balance((int) $customer->id, (int) $challenge->id) === '0.00', 'Reservation or original challenge identity changed.');
        // Reservation intentionally reduced savings liability to zero. Re-run
        // every other original eligibility check, not the pre-reservation balance rule.
        $assessment = $this->eligibility->assess($challenge, $payout->id);
        foreach ($assessment['checks'] as $name => $passed) {
            $this->require($name === 'liability_matches' || $passed === true, 'Current eligibility check failed: '.$name);
        }
        $this->require(bccomp($assessment['recorded_funding'], $payout->net_amount, 2) === 0, 'Recorded funding changed after reservation.');
        $fingerprint = $this->financial->fingerprint($challenge, $payout, $account, $maturity);
        $this->require(PayoutAuthorizationEvidence::matches($journal->metadata, ['integrity_version'=>1,'integrity_fingerprint'=>$fingerprint]), 'Authorization evidence changed after reservation. Do not transfer.');
    }

    private function source(int $id, string $type): array
    {
        $source = ExternalFinancialAccount::query()->lockForUpdate()->findOrFail($id);
        $gl = LedgerAccount::query()->lockForUpdate()->findOrFail($source->ledger_account_id);
        $this->require($source->status === 'active' && $source->verified_by && $source->verified_at
            && (int) $source->created_by !== (int) $source->verified_by
            && $source->currency === 'GHS' && $source->account_type === $type
            && $gl->type === 'asset' && $gl->currency === 'GHS', 'A verified active GHS source account and mapped asset GL are required.');
        return [$source, $gl];
    }

    private function sourceSnapshot(ExternalFinancialAccount $source): array
    {
        return ['id'=>(int) $source->id,'ledger_account_id'=>(int) $source->ledger_account_id,
            'account_code'=>$source->account_code,'account_name'=>$source->account_name,'account_type'=>$source->account_type,
            'provider'=>$source->provider,'masked_identifier'=>$source->account_identifier_masked,
            'identifier_hash'=>$source->account_identifier_hash,'currency'=>$source->currency,
            'verified_by'=>(int) $source->verified_by,'verified_at'=>$source->verified_at?->toIso8601String()];
    }

    private function instruction(SavingsPayoutRequest $payout, User $actor, DS ...$allowed): PayoutDisbursement
    {
        $this->require($payout->status === PS::Processing, 'Payout is not processing.');
        $d = $payout->disbursements()->where('active_slot',1)->lockForUpdate()->sole();
        $this->require(in_array($d->status,$allowed,true) && (int) $d->prepared_by === (int) $actor->id
            && $d->currency === $payout->currency && $d->amount === $payout->net_amount, 'Instruction state, amount or assigned processor is invalid.');
        return $d;
    }

    private function officer(User $actor): void
    {
        abort_unless($actor->is_active && $actor->hasVerifiedEmail() && !$actor->must_change_password && !$actor->hasRole('customer')
            && $actor->hasPermissionTo('savings-payouts.view') && $actor->hasPermissionTo('savings-payouts.process'), 403);
    }

    private function event(User $actor, SavingsPayoutRequest $payout, PayoutDisbursement $d, string $action, PS $previous = PS::Processing): void
    {
        $meta = ['disbursement_id'=>$d->id,'disbursement_status'=>$d->status->value,'currency'=>$d->currency,'amount'=>$d->amount];
        (new SavingsPayoutEvent())->forceFill(['savings_payout_request_id'=>$payout->id,'actor_id'=>$actor->id,
            'event'=>$action,'previous_status'=>$previous->value,'new_status'=>$payout->status->value,'metadata'=>$meta,'occurred_at'=>now()])->save();
        $this->audit->record($actor,$action,'savings_payout_request',(int) $payout->id,$meta);
    }

    private function require(bool $valid, string $message): void
    {
        if (!$valid) throw ValidationException::withMessages(['payout'=>$message]);
    }
}
