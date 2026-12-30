<?php

namespace App\Services\Savings;

use App\Enums\SavingsPayoutPostingType;
use App\Enums\SavingsPayoutStatus;
use App\Models\{User, SavingsPayoutRequest, SavingsPayoutPosting, SavingsPayoutEvent, LedgerAccount, LedgerTransaction, LedgerEntry, CustomerLedgerEntry};
use App\Services\Finance\{CustomerLiabilityService, FinancialAuditService, LedgerJournalSealService, PayoutReservationJournalIntegrityService};
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use RuntimeException;

final class SavingsPayoutReservationService
{
    public function __construct(
        private readonly SavingsPayoutRevalidationService $revalidation,
        private readonly LedgerJournalSealService $seals,
        private readonly PayoutReservationJournalIntegrityService $integrity,
        private readonly CustomerLiabilityService $liability,
        private readonly FinancialAuditService $audit,
    ) {}

    public function reserve(User $actor, SavingsPayoutRequest $payout): SavingsPayoutPosting
    {
        abort_unless(app()->environment('local', 'testing')
            && config('payouts.financial_processing_enabled', false)
            && !config('payouts.settlement_enabled', false), 503,
            'Reservation is available only in enabled development/testing environments; settlement must remain disabled.');
        abort_unless(in_array(DB::getDriverName(), ['mysql', 'mariadb'], true), 503, 'Reservation requires MySQL or MariaDB.');
        $this->assertOfficer($actor);

        if (DB::transactionLevel() !== 0) {
            throw new LogicException('Reservation requires a fresh outer transaction.');
        }

        return DB::transaction(function () use ($actor, $payout) {
            // First database operation obtains the shared R.5B mutex and aligned row locks.
            $assessment = $this->revalidation->assertAuthorizedForReservation($payout);
            $payout = SavingsPayoutRequest::query()->lockForUpdate()->findOrFail($payout->id);
            $actor = User::query()->findOrFail($actor->id);
            $this->assertOfficer($actor);
            abort_if(in_array((int) $actor->id, [
                (int) $payout->user_id, (int) $payout->assigned_to,
                (int) $payout->reviewed_by, (int) $payout->authorized_by,
            ], true), 403, 'A separate financial processing officer is required.');

            $amount = Money::toDecimal(Money::toPesewas((string) $payout->net_amount));
            if ($payout->type !== 'maturity' || bccomp($amount, '0.00', 2) <= 0
                || bccomp($payout->gross_amount, $amount, 2) !== 0
                || bccomp($payout->deduction_amount, '0.00', 2) !== 0
                || $payout->currency !== 'GHS') {
                throw ValidationException::withMessages(['payout' => 'Only full, deduction-free GHS maturity payouts are supported.']);
            }

            // Fixed codes match the existing contribution engine and SQL protections.
            if (config('payouts.ledger_accounts.customer_savings_liability') !== '2001'
                || config('payouts.ledger_accounts.withdrawals_payable') !== '2003') {
                throw new RuntimeException('Payout ledger account configuration mismatch.');
            }

            $accounts = LedgerAccount::query()->whereIn('code', ['2001', '2003'])
                ->orderBy('code')->lockForUpdate()->get()->keyBy('code');
            foreach (['2001', '2003'] as $code) {
                $account = $accounts->get($code);
                if (!$account || $account->type !== 'liability' || $account->currency !== 'GHS') {
                    throw new RuntimeException('Required GHS liability account is missing or invalid.');
                }
            }

            $eventKey = PayoutReservationJournalIntegrityService::eventKey((int) $payout->id);
            if (LedgerTransaction::query()->where('event_key', $eventKey)->exists()) {
                throw ValidationException::withMessages(['payout' => 'A reservation journal already exists. Investigate before retrying.']);
            }

            $postedAt = now()->startOfSecond();
            $journal = new LedgerTransaction();
            $journal->forceFill([
                'event_key' => $eventKey, 'payment_id' => null,
                'transaction_type' => 'payout_reservation',
                'reversal_of_id' => null, 'description' => 'Savings payout reservation: '.$payout->reference,
                'posted_by' => $actor->id, 'posted_at' => $postedAt,
                'metadata' => [
                    'payout_id' => (int) $payout->id,
                    'review_round' => $payout->review_round,
                    'integrity_version' => $assessment['integrity_version'],
                    'integrity_fingerprint' => $assessment['integrity_fingerprint'],
                ],
            ])->save();

            $debit = new LedgerEntry();
            $debit->forceFill([
                'ledger_transaction_id' => $journal->id,
                'ledger_account_id' => $accounts->get('2001')->id,
                'side' => 'debit', 'amount' => $amount,
            ])->save();

            $credit = new LedgerEntry();
            $credit->forceFill([
                'ledger_transaction_id' => $journal->id,
                'ledger_account_id' => $accounts->get('2003')->id,
                'side' => 'credit', 'amount' => $amount,
            ])->save();

            $customerEntry = new CustomerLedgerEntry();
            $customerEntry->forceFill([
                'ledger_transaction_id' => $journal->id, 'ledger_entry_id' => $debit->id,
                'user_id' => $payout->user_id, 'savings_challenge_id' => $payout->savings_challenge_id,
                'entry_type' => 'payout_reservation', 'side' => 'debit',
                'amount' => $amount, 'posted_at' => $postedAt,
            ])->save();

            $this->seals->seal($journal, (int) $actor->id);
            $this->seals->assertSealValid($journal);

            $posting = new SavingsPayoutPosting();
            $posting->forceFill([
                'savings_payout_request_id' => $payout->id,
                'ledger_transaction_id' => $journal->id,
                'posting_type' => SavingsPayoutPostingType::Reservation,
                'currency' => 'GHS', 'amount' => $amount,
                'posted_by' => $actor->id, 'posted_at' => $postedAt,
            ])->save();

            if (bccomp($this->liability->balance((int) $payout->user_id, (int) $payout->savings_challenge_id), '0.00', 2) !== 0) {
                throw new RuntimeException('Reservation did not reduce the challenge liability to zero.');
            }

            $payout->forceFill(['status' => SavingsPayoutStatus::Approved])->save();
            $this->integrity->assertPosted($journal);

            $metadata = [
                'review_round' => $payout->review_round, 'amount' => $amount,
                'currency' => 'GHS', 'journal_id' => $journal->id, 'posting_id' => $posting->id,
                'previous_status' => SavingsPayoutStatus::Authorized->value,
                'new_status' => SavingsPayoutStatus::Approved->value,
            ];
            $event = new SavingsPayoutEvent();
            $event->forceFill([
                'savings_payout_request_id' => $payout->id, 'actor_id' => $actor->id,
                'event' => 'payout.funds_reserved', 'previous_status' => 'authorized',
                'new_status' => 'approved', 'metadata' => $metadata, 'occurred_at' => $postedAt,
            ])->save();
            $this->audit->record($actor, 'payout.funds_reserved', 'savings_payout_request', (int) $payout->id, $metadata);

            return $posting;
        }, 3);
    }

    private function assertOfficer(User $actor): void
    {
        abort_unless($actor->is_active && $actor->hasVerifiedEmail()
            && !$actor->must_change_password && !$actor->hasRole('customer')
            && $actor->hasPermissionTo('savings-payouts.view')
            && $actor->hasPermissionTo('savings-payouts.process'), 403);
    }
}
