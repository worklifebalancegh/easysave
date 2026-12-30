<?php

namespace App\Services\Savings;

use App\Models\User;
use App\Models\CustomerProfile;
use App\Models\SavingsChallenge;
use App\Models\SavingsPayoutRequest;
use App\Models\CustomerPayoutAccount;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;
use LogicException;

class SavingsPayoutRevalidationService
{
    public function __construct(
        private SavingsPayoutEligibilityService $eligibility,
        private SavingsPayoutRequestService $requests,
        private PayoutFinancialIntegrityService $integrity
    ) {}

    public function assess(
        SavingsPayoutRequest $payout
    ): array {

        if (DB::transactionLevel() < 1) {

            throw new LogicException(
                'Payout revalidation requires a transaction.'
            );
        }

        $customer = User::query()
            ->lockForUpdate()
            ->findOrFail($payout->user_id);

        $profile = CustomerProfile::query()
            ->where('user_id', $customer->id)
            ->lockForUpdate()
            ->firstOrFail();

        $challenge = SavingsChallenge::query()
            ->lockForUpdate()
            ->findOrFail(
                $payout->savings_challenge_id
            );

        if (
            !$customer->is_active
            || !$customer->hasRole('customer')
            || !$customer->hasVerifiedEmail()
            || $customer->account_status !== 'approved'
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
                'Customer identity or account eligibility has changed.'
            );
        }

        if (
            (int) $challenge->user_id
                !== (int) $customer->id
        ) {

            $this->reject(
                'Savings challenge ownership mismatch.'
            );
        }

        $account = CustomerPayoutAccount::query()
            ->where('user_id', $customer->id)
            ->lockForUpdate()
            ->findOrFail(
                $payout->customer_payout_account_id
            );

        $this->requests->assertPayoutAccount(
            $customer,
            $account
        );

        $snapshot = $payout->payout_account_snapshot;

        if (
            (int) $snapshot['account_id']
                !== (int) $account->id

            || !hash_equals(
                $snapshot['account_fingerprint'],
                $account->account_fingerprint
            )

            || $snapshot['account_type']
                !== $account->account_type

            || $snapshot['provider_code']
                !== $account->provider_code

            || $snapshot['currency']
                !== $account->currency

            || $snapshot['account_identifier']
                !== $account->account_identifier

            || $snapshot['account_holder_name']
                !== $account->account_holder_name
        ) {

            $this->reject(
                'The original payout destination has changed.'
            );
        }

        $maturity = $challenge->maturity()
            ->lockForUpdate()
            ->firstOrFail();

        if (
            (int) $maturity->id
                !== (int) $payout
                    ->savings_challenge_maturity_id
        ) {

            $this->reject(
                'The original maturity record has changed.'
            );
        }

        /*
         * The eligibility engine must ignore only this
         * existing payout when checking duplicate requests.
         */

        $assessment = $this->eligibility->assess(
            $challenge,
            $payout->id
        );

        if (!$assessment['eligible']) {

            $this->reject(
                'The savings challenge failed payout revalidation.'
            );
        }

        if (
            $payout->currency !== 'GHS'

            || bccomp(
                $assessment['ledger_balance'],
                $payout->gross_amount,
                2
            ) !== 0

            || bccomp(
                $payout->deduction_amount,
                '0.00',
                2
            ) !== 0

            || bccomp(
                $payout->gross_amount,
                $payout->net_amount,
                2
            ) !== 0

            || bccomp(
                $payout->net_amount,
                '0.00',
                2
            ) <= 0
        ) {

            $this->reject(
                'The current payable balance does not match the request.'
            );
        }

        $fingerprint = $this->integrity->fingerprint($challenge, $payout, $account, $maturity);

        // Return only non-sensitive review evidence.

        return [
            'eligible' => true,
            'integrity_version' => 1,
            'integrity_fingerprint' => $fingerprint,
            'customer_id' => $customer->id,
            'challenge_id' => $challenge->id,
            'maturity_id' => $maturity->id,
            'payout_account_id' => $account->id,
            'ledger_balance' =>
                $assessment['ledger_balance'],
            'net_amount' => $payout->net_amount,
            'currency' => $payout->currency,
            'assessed_at' => now()->toIso8601String(),
        ];
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages([
            'payout' => $message,
        ]);
    }
}
