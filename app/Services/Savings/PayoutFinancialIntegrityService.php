<?php

namespace App\Services\Savings;

use App\Models\{SavingsChallenge, SavingsPayoutRequest, CustomerPayoutAccount, SavingsChallengeMaturity, FinancialReconciliationException};
use App\Services\SavingsScheduleFingerprint;
use App\Services\Finance\{LedgerJournalSealService, ContributionPostingIntegrityService};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class PayoutFinancialIntegrityService
{
    public function __construct(
        private SavingsScheduleFingerprint $schedules,
        private LedgerJournalSealService $seals,
        private ContributionPostingIntegrityService $contributions,
    ) {}

    // Caller must hold customer, profile, challenge, account, maturity and payout locks.
    public function fingerprint(SavingsChallenge $challenge, SavingsPayoutRequest $payout, CustomerPayoutAccount $account, SavingsChallengeMaturity $maturity): string
    {
        if (DB::transactionLevel() < 1) {
            throw new RuntimeException('Financial integrity assessment requires a transaction.');
        }
        $acceptance = $challenge->acceptance()->firstOrFail();
        $schedule = $this->schedules->fromStored($challenge->schedules()->get());
        if (!hash_equals((string) $challenge->schedule_hash, $schedule) || !hash_equals((string) $acceptance->schedule_hash, $schedule)) {
            $this->reject('Accepted savings schedule integrity failure.');
        }
        // Conservative initial policy: any unresolved reconciliation exception blocks authorization.
        if (FinancialReconciliationException::query()->where('status', '!=', 'resolved')->exists()) {
            $this->reject('Unresolved financial reconciliation exceptions require investigation before payout authorization.');
        }
        $payments = $challenge->payments()->where('status', 'approved')->orderBy('id')->get();
        $evidence = [];
        foreach ($payments as $payment) {
            $journal = $payment->ledgerTransaction()->first();
            if (!$journal) {
                $this->reject('Approved contribution has no financial journal.');
            }
            try {
                $this->contributions->assertValid($journal);
                $this->seals->assertSealValid($journal);
            } catch (RuntimeException $exception) {
                report($exception);
                $this->reject('Contribution journal integrity verification failed.');
            }
            $evidence[] = [(string) $payment->id, (string) $journal->id, $journal->seal()->firstOrFail()->integrity_hash];
        }
        if (!$evidence) {
            $this->reject('No verified contribution journals found.');
        }
        return hash('sha256', json_encode([
            'version' => 1,
            'payout' => (string) $payout->id,
            'round' => (string) $payout->review_round,
            'customer' => (string) $challenge->user_id,
            'challenge' => (string) $challenge->id,
            'acceptance' => (string) $acceptance->id,
            'agreement' => $acceptance->agreement_hash,
            'schedule' => $schedule,
            'maturity' => (string) $maturity->id,
            'maturity_date' => $maturity->maturity_date->toDateString(),
            'account' => (string) $account->id,
            'destination' => $account->account_fingerprint,
            'branch' => $account->branch_name,
            'verified_at' => $account->verified_at?->toIso8601String(),
            'currency' => $payout->currency,
            'gross' => (string) $payout->gross_amount,
            'net' => (string) $payout->net_amount,
            'journals' => $evidence,
        ], JSON_THROW_ON_ERROR));
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['payout' => $message]);
    }
}
