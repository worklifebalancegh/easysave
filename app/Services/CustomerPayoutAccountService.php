<?php

namespace App\Services;

use App\Enums\PayoutAccountStatus;
use App\Models\User;
use App\Models\CustomerPayoutAccount;
use App\Models\CustomerPayoutAccountReview;
use App\Services\Finance\FinancialAuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class CustomerPayoutAccountService
{
    public function __construct(
        private FinancialAuditService $audit
    ) {}

    public function register(
        User $customer,
        array $input
    ): CustomerPayoutAccount {

        $data = Validator::make($input, [

            'account_type' => [
                'required',
                Rule::in(['mobile_money', 'bank']),
            ],

            'provider_code' => [
                'required',
                'string',
                'max:50',
            ],

            'account_holder_name' => [
                'required',
                'string',
                'min:2',
                'max:150',
            ],

            'account_identifier' => [
                'required',
                'string',
                'max:40',
            ],

            'branch_name' => [
                'nullable',
                'string',
                'max:150',
            ],

            'confirm_ownership' => [
                'required',
                'accepted',
            ],

        ])->validate();

        $type = $data['account_type'];

        $provider = strtoupper(
            trim($data['provider_code'])
        );

        $providers = $type === 'mobile_money'

            ? config('payouts.mobile_money_providers')

            : config('payouts.banks');

        if (!array_key_exists($provider, $providers)) {

            throw ValidationException::withMessages([
                'provider_code' =>
                    'Select a valid financial institution.',
            ]);
        }

        $identifier = $this->normalizeIdentifier(
            $type,
            $data['account_identifier']
        );

        $fingerprint = $this->fingerprint(
            $type,
            $provider,
            $identifier
        );

        $holderName = trim(
            $data['account_holder_name']
        );

        if (mb_strlen($holderName) < 2) {

            throw ValidationException::withMessages([
                'account_holder_name' =>
                    'Enter a valid account holder name.',
            ]);
        }

        return DB::transaction(function () use (
            $customer,
            $data,
            $type,
            $provider,
            $identifier,
            $fingerprint,
            $holderName
        ) {

            $customer = $this->lockCustomer(
                $customer->id,
                true
            );

            $existing = $customer
                ->payoutAccounts()
                ->nonDeactivated();

            if (
                (clone $existing)->count()
                    >= config('payouts.maximum_accounts')
            ) {

                throw ValidationException::withMessages([
                    'account_identifier' =>
                        'You have reached the maximum number '
                        . 'of payout accounts. Deactivate '
                        . 'an existing account first.',
                ]);
            }

            if (
                (clone $existing)
                    ->where(
                        'account_fingerprint',
                        $fingerprint
                    )->exists()
            ) {

                throw ValidationException::withMessages([
                    'account_identifier' =>
                        'This payout account is already registered.',
                ]);
            }

            $account = new CustomerPayoutAccount();

            $account->forceFill([

                'reference' => (string) Str::uuid(),

                'user_id' => $customer->id,

                'account_type' => $type,

                'provider_code' => $provider,

                'account_holder_name' => $holderName,

                'account_identifier' => $identifier,

                'account_fingerprint' => $fingerprint,

                'masked_identifier' =>
                    '**** ' . substr($identifier, -4),

                'branch_name' => $type === 'bank'
                    ? ($data['branch_name'] ?? null)
                    : null,

                'currency' => 'GHS',

                'status' => PayoutAccountStatus::Pending,

                'is_default' => false,

                'ownership_confirmed_at' => now(),

            ])->save();

            $this->audit->record(
                $customer,
                'customer_payout_account.registered',
                'customer_payout_account',
                $account->id,
                [
                    'account_type' => $type,
                    'provider_code' => $provider,
                ]
            );

            return $account;

        }, 3);
    }

    public function review(
        CustomerPayoutAccount $account,
        User $officer,
        array $input
    ): CustomerPayoutAccount {

        abort_unless(
            $officer->hasRole('admin')

            && $officer->is_active

            && $officer->can(
                'customer-payout-accounts.verify'
            ),
            403
        );

        $data = Validator::make($input, [

            'decision' => [
                'required',
                Rule::in(['verified', 'rejected']),
            ],

            'verification_method' => [
                'nullable',
                'required_if:decision,verified',
                Rule::in(array_keys(
                    config('payouts.verification_methods')
                )),
            ],

            'evidence_reference' => [
                'nullable',
                'required_if:decision,verified',
                'string',
                'min:5',
                'max:500',
            ],

            'notes' => [
                'required',
                'string',
                'min:20',
                'max:2000',
            ],

            'confirm_ownership' => [
                'required_if:decision,verified',
                'accepted_if:decision,verified',
            ],

        ])->validate();

        return DB::transaction(function () use (
            $account,
            $officer,
            $data
        ) {

            $approved = $data['decision'] === 'verified';

            $customer = $this->lockCustomer(
                $account->user_id,
                $approved
            );

            $account = $customer
                ->payoutAccounts()
                ->lockForUpdate()
                ->findOrFail($account->id);

            abort_if(
                (int) $customer->id === (int) $officer->id,
                403,
                'You cannot verify your own payout account.'
            );

            abort_unless(
                $account->status
                    === PayoutAccountStatus::Pending,
                409,
                'This account has already been reviewed.'
            );

            if ($approved) {

                $method = $data['verification_method'];

                $allowedMethods =
                    $account->account_type === 'bank'

                    ? [
                        'provider_name_enquiry',
                        'bank_ownership_confirmation',
                    ]

                    : [
                        'provider_name_enquiry',
                        'provider_ownership_confirmation',
                    ];

                abort_unless(
                    in_array(
                        $method,
                        $allowedMethods,
                        true
                    ),
                    422,
                    'Invalid verification method.'
                );
            }

            $review = new CustomerPayoutAccountReview();

            $review->forceFill([

                'customer_payout_account_id' =>
                    $account->id,

                'reviewed_by' => $officer->id,

                'decision' => $data['decision'],

                'verification_method' => $approved
                    ? $data['verification_method']
                    : null,

                'evidence_reference' => $approved
                    ? $data['evidence_reference']
                    : null,

                'notes' => $data['notes'],

                'created_at' => now(),

            ])->save();

            $account->forceFill([

                'status' => $approved

                    ? PayoutAccountStatus::Verified

                    : PayoutAccountStatus::Rejected,

                'verified_by' => $approved
                    ? $officer->id
                    : null,

                'verified_at' => $approved
                    ? now()
                    : null,

                'is_default' => false,

            ])->save();

            $this->audit->record(
                $officer,

                $approved
                    ? 'customer_payout_account.verified'
                    : 'customer_payout_account.rejected',

                'customer_payout_account',

                $account->id,

                [
                    'review_id' => $review->id,
                    'customer_id' => $customer->id,
                ]
            );

            return $account;

        }, 3);
    }

    public function setDefault(
        User $customer,
        CustomerPayoutAccount $account
    ): void {

        DB::transaction(function () use (
            $customer,
            $account
        ) {

            $customer = $this->lockCustomer(
                $customer->id,
                true
            );

            $account = $customer
                ->payoutAccounts()
                ->lockForUpdate()
                ->findOrFail($account->id);

            abort_unless(
                $account->isVerified(),
                422,
                'Only verified payout accounts '
                . 'can be selected as default.'
            );

            if ($account->is_default) {
                return;
            }

            $previous = $customer
                ->payoutAccounts()
                ->where('is_default', true)
                ->lockForUpdate()
                ->get();

            foreach ($previous as $oldAccount) {

                $oldAccount->forceFill([
                    'is_default' => false,
                ])->save();
            }

            $account->forceFill([
                'is_default' => true,
            ])->save();

            $this->audit->record(
                $customer,
                'customer_payout_account.default_changed',
                'customer_payout_account',
                $account->id,
                [
                    'previous_account_ids' =>
                        $previous->pluck('id')->all(),
                ]
            );

        }, 3);
    }

    public function deactivate(
        User $customer,
        CustomerPayoutAccount $account
    ): void {

        DB::transaction(function () use (
            $customer,
            $account
        ) {

            $customer = $this->lockCustomer(
                $customer->id,
                false
            );

            abort_unless(
                $customer->is_active,
                403
            );

            $account = $customer
                ->payoutAccounts()
                ->lockForUpdate()
                ->findOrFail($account->id);

            abort_unless(
                $account->status->canBeDeactivated(),
                409,
                'This account is already deactivated.'
            );

            $previousStatus = $account->status->value;

            $wasDefault = $account->is_default;

            $account->forceFill([

                'status' =>
                    PayoutAccountStatus::Deactivated,

                'is_default' => false,

                'deactivated_at' => now(),

            ])->save();

            $this->audit->record(
                $customer,
                'customer_payout_account.deactivated',
                'customer_payout_account',
                $account->id,
                [
                    'previous_status' => $previousStatus,
                    'was_default' => $wasDefault,
                ]
            );

        }, 3);
    }

    private function lockCustomer(
        int $customerId,
        bool $requireEligibility
    ): User {

        $customer = User::query()
            ->lockForUpdate()
            ->findOrFail($customerId);

        abort_unless(
            $customer->hasRole('customer')

            && !$customer->hasRole('admin'),

            403
        );

        if (!$requireEligibility) {
            return $customer;
        }

        abort_unless(
            $customer->is_active

            && $customer->account_status === 'approved',

            403
        );

        $profile = $customer
            ->customerProfile()
            ->lockForUpdate()
            ->firstOrFail();

        abort_unless(
            $profile->kyc_status === 'verified',
            403,
            'Identity verification is required.'
        );

        abort_if(
            $profile->correctionRequests()
                ->where('status', 'pending')
                ->exists(),

            409,

            'Complete your pending profile correction '
            . 'before registering or selecting payout accounts.'
        );

        return $customer;
    }

    private function normalizeIdentifier(
        string $type,
        string $identifier
    ): string {

        $identifier = preg_replace(
            '/[\s-]+/u',
            '',
            trim($identifier)
        );

        if ($type === 'mobile_money') {

            if (str_starts_with($identifier, '+')) {

                $identifier = substr($identifier, 1);
            }

            if (str_starts_with($identifier, '0')) {

                $identifier =
                    '233' . substr($identifier, 1);
            }

            if (!preg_match(
                '/^233[0-9]{9}$/D',
                $identifier
            )) {

                throw ValidationException::withMessages([
                    'account_identifier' =>
                        'Enter a valid Ghanaian '
                        . 'Mobile Money number.',
                ]);
            }

            return $identifier;
        }

        if (!preg_match(
            '/^[0-9]{6,30}$/D',
            $identifier
        )) {

            throw ValidationException::withMessages([
                'account_identifier' =>
                    'Enter a valid bank account number.',
            ]);
        }

        return $identifier;
    }

    private function fingerprint(
        string $type,
        string $provider,
        string $identifier
    ): string {

        $key = config('payouts.account_hmac_key');

        if (
            !is_string($key)

            || !preg_match(
                '/^[a-fA-F0-9]{64}$/D',
                $key
            )
        ) {

            throw new RuntimeException(
                'Payout account security key '
                . 'is not configured correctly.'
            );
        }

        return hash_hmac(
            'sha256',

            implode(':', [
                'v1',
                'GHS',
                $type,
                $provider,
                $identifier,
            ]),

            hex2bin($key)
        );
    }
}
