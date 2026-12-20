<?php

namespace App\Services\Savings;

use App\Enums\SavingsPayoutStatus;
use App\Models\User;
use App\Models\CustomerProfile;
use App\Models\SavingsChallenge;
use App\Models\CustomerPayoutAccount;
use App\Models\SavingsPayoutRequest;
use App\Models\SavingsPayoutEvent;
use App\Services\Finance\FinancialAuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SavingsPayoutRequestService
{
    public function __construct(
        private SavingsPayoutEligibilityService $eligibility,
        private FinancialAuditService $audit
    ) {}

    public function create(
        User $customer,
        SavingsChallenge $challenge,
        array $preview
    ): SavingsPayoutRequest {

        abort_unless(
            config('payouts.requests_enabled'),
            503,
            'Payout requests are currently unavailable.'
        );

        return DB::transaction(function () use (
            $customer,
            $challenge,
            $preview
        ) {

            $customer = User::query()
                ->lockForUpdate()
                ->findOrFail($customer->id);

            $profile = CustomerProfile::query()
                ->where('user_id', $customer->id)
                ->lockForUpdate()
                ->firstOrFail();

            $challenge = SavingsChallenge::query()
                ->lockForUpdate()
                ->findOrFail($challenge->id);

            abort_unless(
                (int) $challenge->user_id
                    === (int) $customer->id,
                404
            );

            $this->assertCustomer($customer, $profile);

            if (
                (int) $preview['customer_id']
                    !== (int) $customer->id

                || (int) $preview['challenge_id']
                    !== (int) $challenge->id
            ) {
                $this->reject(
                    'The payout preview is invalid.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Idempotency
            |--------------------------------------------------------------------------
            */

            $existing = SavingsPayoutRequest::query()
                ->where(
                    'request_token',
                    $preview['token']
                )
                ->first();

            if ($existing) {

                abort_unless(
                    (int) $existing->user_id
                        === (int) $customer->id

                    && (int) $existing->savings_challenge_id
                        === (int) $challenge->id

                    && (int) $existing->customer_payout_account_id
                        === (int) $preview['payout_account_id'],
                    409
                );

                return $existing;
            }

            if (
                now()->timestamp >=
                    (int) $preview['expires_at']
            ) {
                $this->reject(
                    'Your payout preview has expired.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Duplicate payout prevention
            |--------------------------------------------------------------------------
            */

            if (
                SavingsPayoutRequest::query()
                    ->where(
                        'savings_challenge_id',
                        $challenge->id
                    )
                    ->blocking()
                    ->exists()
            ) {
                $this->reject(
                    'A payout request already exists for this challenge.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Selected payout account
            |--------------------------------------------------------------------------
            */

            $account = CustomerPayoutAccount::query()
                ->where('user_id', $customer->id)
                ->lockForUpdate()
                ->findOrFail(
                    $preview['payout_account_id']
                );

            $this->assertPayoutAccount(
                $customer,
                $account
            );

            /*
            |--------------------------------------------------------------------------
            | Reassess eligibility
            |--------------------------------------------------------------------------
            */

            $assessment = $this->eligibility
                ->assess($challenge);

            if (!$assessment['eligible']) {

                $this->reject(
                    'Your savings are no longer eligible for payout. '
                    .'Please contact customer support.'
                );
            }

            $maturity = $challenge->maturity()
                ->lockForUpdate()
                ->firstOrFail();

            /*
            |--------------------------------------------------------------------------
            | Authoritative payout calculation
            |--------------------------------------------------------------------------
            */

            $gross = bcadd(
                $assessment['ledger_balance'],
                '0.00',
                2
            );

            // No automatic deductions in Phase 3D.2.

            $deduction = '0.00';

            $net = bcsub(
                $gross,
                $deduction,
                2
            );

            if (bccomp($net, '0.00', 2) <= 0) {
                $this->reject(
                    'No payable savings balance is available.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Verify authorized preview
            |--------------------------------------------------------------------------
            */

            if (
                bccomp(
                    $gross,
                    $preview['gross_amount'],
                    2
                ) !== 0

                || bccomp(
                    $net,
                    $preview['net_amount'],
                    2
                ) !== 0

                || $preview['currency'] !== 'GHS'

                || (int) $preview['maturity_id']
                    !== (int) $maturity->id

                || !hash_equals(
                    $preview['account_fingerprint'],
                    $account->account_fingerprint
                )
            ) {
                $this->reject(
                    'Your payout details have changed. '
                    .'Please generate a new preview.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Create payout request
            |--------------------------------------------------------------------------
            */

            $payout = new SavingsPayoutRequest();

            $payout->forceFill([
                'reference' =>
                    'PAY-'.strtoupper((string) Str::ulid()),

                'request_token' =>
                    $preview['token'],

                'user_id' => $customer->id,

                'savings_challenge_id' =>
                    $challenge->id,

                'customer_payout_account_id' =>
                    $account->id,

                'savings_challenge_maturity_id' =>
                    $maturity->id,

                'type' => 'maturity',

                'currency' => 'GHS',

                'gross_amount' => $gross,

                'deduction_amount' => $deduction,

                'net_amount' => $net,

                'payout_account_snapshot' =>
                    $this->accountSnapshot($account),

                'eligibility_snapshot' =>
                    $assessment,

                'status' =>
                    SavingsPayoutStatus::Requested,

                'active_slot' => 1,

                'authorized_at' => now(),

                'requested_at' => now(),
            ])->save();

            $this->recordEvent(
                $payout,
                $customer,
                'payout.requested',
                null,
                SavingsPayoutStatus::Requested
            );

            $this->audit->record(
                $customer,
                'savings_payout.requested',
                'savings_payout_request',
                $payout->id,
                [
                    'reference' => $payout->reference,

                    'challenge_id' => $challenge->id,

                    'payout_account_id' => $account->id,

                    'amount' => $net,

                    'currency' => 'GHS',
                ]
            );

            return $payout;

        }, 3);
    }

    public function cancel(
        User $customer,
        SavingsPayoutRequest $payout
    ): SavingsPayoutRequest {

        return DB::transaction(function () use (
            $customer,
            $payout
        ) {

            $customer = User::query()
                ->lockForUpdate()
                ->findOrFail($customer->id);

            abort_unless(
                $customer->is_active
                && $customer->hasRole('customer'),
                403
            );

            $challenge = SavingsChallenge::query()
                ->lockForUpdate()
                ->findOrFail(
                    $payout->savings_challenge_id
                );

            $payout = SavingsPayoutRequest::query()
                ->lockForUpdate()
                ->findOrFail($payout->id);

            abort_unless(
                (int) $payout->user_id
                    === (int) $customer->id

                && (int) $challenge->user_id
                    === (int) $customer->id,
                404
            );

            if (!$payout->canCustomerCancel()) {

                $this->reject(
                    'This payout request can no longer be cancelled.'
                );
            }

            $previous = $payout->status;

            $payout->forceFill([
                'status' =>
                    SavingsPayoutStatus::Cancelled,

                'active_slot' => null,

                'cancelled_at' => now(),
            ])->save();

            $this->recordEvent(
                $payout,
                $customer,
                'payout.cancelled',
                $previous,
                SavingsPayoutStatus::Cancelled
            );

            $this->audit->record(
                $customer,
                'savings_payout.cancelled',
                'savings_payout_request',
                $payout->id,
                [
                    'reference' => $payout->reference,
                ]
            );

            return $payout;

        }, 3);
    }

    public function assertPayoutAccount(
        User $customer,
        CustomerPayoutAccount $account
    ): void {

        if (
            (int) $account->user_id
                !== (int) $customer->id

            || !$account->isVerified()

            || $account->currency !== 'GHS'

            || !$account->verified_at

            || !$account->verified_by

            || !$account->ownership_confirmed_at

            || (int) $account->verified_by
                === (int) $customer->id

            || !in_array(
                $account->account_type,
                ['mobile_money', 'bank'],
                true
            )
        ) {
            $this->reject(
                'A verified customer-owned payout account is required.'
            );
        }
    }

    private function assertCustomer(
        User $customer,
        CustomerProfile $profile
    ): void {

        if (
            !$customer->is_active

            || !$customer->hasRole('customer')

            || $customer->account_status !== 'approved'

            || !$customer->hasVerifiedEmail()

            || $customer->must_change_password

            || $profile->kyc_status !== 'verified'

            || !method_exists(
                $profile,
                'correctionRequests'
            )

            || $profile->correctionRequests()
                ->where('status', 'pending')
                ->exists()
        ) {
            $this->reject(
                'Your account is not currently eligible for payouts.'
            );
        }
    }

    private function accountSnapshot(
        CustomerPayoutAccount $account
    ): array {

        return [
            'account_id' => $account->id,

            'account_type' => $account->account_type,

            'provider_code' => $account->provider_code,

            'account_holder_name' =>
                $account->account_holder_name,

            'account_identifier' =>
                $account->account_identifier,

            'account_fingerprint' =>
                $account->account_fingerprint,

            'masked_identifier' =>
                $account->masked_identifier,

            'branch_name' =>
                $account->branch_name,

            'currency' => $account->currency,

            'verified_by' => $account->verified_by,

            'verified_at' =>
                $account->verified_at->toIso8601String(),
        ];
    }

    private function recordEvent(
        SavingsPayoutRequest $payout,
        User $actor,
        string $event,
        ?SavingsPayoutStatus $previous,
        SavingsPayoutStatus $next
    ): void {

        $record = new SavingsPayoutEvent();

        $record->forceFill([
            'savings_payout_request_id' => $payout->id,

            'actor_id' => $actor->id,

            'event' => $event,

            'previous_status' => $previous?->value,

            'new_status' => $next->value,

            'metadata' => [],

            'occurred_at' => now(),
        ])->save();
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages([
            'payout' => $message,
        ]);
    }
}
