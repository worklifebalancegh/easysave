<?php

namespace App\Services;

use App\Models\User;
use App\Models\CustomerProfile;
use App\Models\ProfileCorrectionRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProfileCorrectionService
{
    public const REGIONS = [
        'Ahafo',
        'Ashanti',
        'Bono',
        'Bono East',
        'Central',
        'Eastern',
        'Greater Accra',
        'North East',
        'Northern',
        'Oti',
        'Savannah',
        'Upper East',
        'Upper West',
        'Volta',
        'Western',
        'Western North',
    ];

    /**
     * Submit a new correction request.
     */
    public function submit(
        User $customer,
        string $field,
        string $proposedValue,
        string $reason
    ): ProfileCorrectionRequest {

        abort_unless(
            $customer->hasRole('customer')
            && !$customer->hasRole('admin'),
            403
        );

        $proposedValue = $this->validateValue(
            $field,
            $proposedValue
        );

        $reason = Validator::make(
            ['reason' => trim($reason)],
            [
                'reason' => [
                    'required',
                    'string',
                    'min:20',
                    'max:1000',
                ],
            ]
        )->validate()['reason'];

        return DB::transaction(function () use (
            $customer,
            $field,
            $proposedValue,
            $reason
        ) {

            $customer = User::query()
                ->lockForUpdate()
                ->findOrFail($customer->id);

            abort_if(
                !$customer->is_active
                || $customer->account_status === 'suspended',
                403,
                'Your account is currently restricted.'
            );

            $profile = $customer->customerProfile()
                ->lockForUpdate()
                ->firstOrFail();

            if ($profile->kyc_status === 'pending') {

                throw ValidationException::withMessages([
                    'field' =>
                        'Please wait until your current '
                        . 'identity verification is completed.',
                ]);
            }

            $hasPendingRequest = $customer
                ->profileCorrectionRequests()
                ->where(
                    'status',
                    ProfileCorrectionRequest::PENDING
                )
                ->exists();

            if ($hasPendingRequest) {

                throw ValidationException::withMessages([
                    'field' =>
                        'You already have a correction '
                        . 'request awaiting review.',
                ]);
            }

            $currentValue = $this->currentValue(
                $customer,
                $profile,
                $field
            );

            if ($currentValue === $proposedValue) {

                throw ValidationException::withMessages([
                    'proposed_value' =>
                        'The proposed information is the '
                        . 'same as your existing information.',
                ]);
            }

            $correction = new ProfileCorrectionRequest();

            $correction->forceFill([
                'reference' => (string) Str::uuid(),

                'user_id' => $customer->id,

                'customer_profile_id' => $profile->id,

                'field' => $field,

                'current_value' => $currentValue,

                'proposed_value' => $proposedValue,

                'reason' => $reason,

                'status' =>
                    ProfileCorrectionRequest::PENDING,

                'previous_kyc_status' =>
                    $profile->kyc_status,

                'previous_kyc_submission_id' =>
                    $profile->kyc_submission_id,

                'requires_reverification' => true,
            ]);

            $correction->save();

            return $correction;

        }, 3);
    }

    /**
     * Review a pending correction request.
     */
    public function review(
        ProfileCorrectionRequest $correction,
        User $reviewer,
        string $decision,
        string $notes
    ): ProfileCorrectionRequest {

        abort_unless(
            $reviewer->hasRole('admin')
            && $reviewer->can(
                'profile-corrections.review'
            ),
            403
        );

        abort_if(
            (int) $reviewer->id
                === (int) $correction->user_id,
            403,
            'You cannot review your own correction.'
        );

        $data = Validator::make([
            'decision' => $decision,
            'notes' => trim($notes),
        ], [
            'decision' => [
                'required',
                Rule::in(['approved', 'rejected']),
            ],

            'notes' => [
                'required',
                'string',
                'min:20',
                'max:2000',
            ],
        ])->validate();

        return DB::transaction(function () use (
            $correction,
            $reviewer,
            $data
        ) {

            // Consistent locking order:
            // user -> profile -> correction.

            $customer = User::query()
                ->lockForUpdate()
                ->findOrFail($correction->user_id);

            abort_unless(
                $customer->hasRole('customer')
                && !$customer->hasRole('admin'),
                403
            );

            $profile = $customer->customerProfile()
                ->lockForUpdate()
                ->firstOrFail();

            $correction = ProfileCorrectionRequest::query()
                ->lockForUpdate()
                ->findOrFail($correction->id);

            abort_unless(
                (int) $correction->user_id
                    === (int) $customer->id
                && (int) $correction->customer_profile_id
                    === (int) $profile->id,
                409,
                'Correction ownership mismatch.'
            );

            abort_unless(
                $correction->isPending(),
                409,
                'This request has already been reviewed.'
            );

            if ($data['decision'] === 'approved') {

                abort_if(
                    !$customer->is_active
                    || $customer->account_status === 'suspended',
                    409,
                    'The customer account is restricted.'
                );

                abort_if(
                    $profile->kyc_status === 'pending',
                    409,
                    'Identity verification is currently pending.'
                );

                abort_unless(
                    $profile->kyc_status
                        === $correction->previous_kyc_status
                    && $profile->kyc_submission_id
                        === $correction->previous_kyc_submission_id,
                    409,
                    'The KYC record has changed. '
                    . 'Reject this request and ask the '
                    . 'customer to submit a new one.'
                );

                $currentValue = $this->currentValue(
                    $customer,
                    $profile,
                    $correction->field
                );

                abort_unless(
                    $currentValue === $correction->current_value,
                    409,
                    'The original information has changed.'
                );

                $proposedValue = $this->validateValue(
                    $correction->field,
                    $correction->proposed_value
                );

                $this->applyCorrection(
                    $customer,
                    $profile,
                    $correction->field,
                    $proposedValue
                );

                $correction->applied_at = now();
            }

            $correction->forceFill([
                'status' => $data['decision'],
                'reviewed_by' => $reviewer->id,
                'review_notes' => $data['notes'],
                'reviewed_at' => now(),
            ])->save();

            return $correction;

        }, 3);
    }

    /**
     * Retrieve the original value of a permitted field.
     */
    private function currentValue(
        User $customer,
        CustomerProfile $profile,
        string $field
    ): ?string {

        abort_unless(
            array_key_exists(
                $field,
                ProfileCorrectionRequest::supportedFields()
            ),
            422,
            'Unsupported correction field.'
        );

        if ($field === 'name') {
            return $customer->name;
        }

        if ($field === 'date_of_birth') {

            return $profile->date_of_birth
                ?->format('Y-m-d');
        }

        $value = $profile->getAttribute($field);

        return $value === null
            ? null
            : (string) $value;
    }

    /**
     * Validate proposed information based on the field.
     */
    private function validateValue(
        string $field,
        string $value
    ): string {

        $rules = match ($field) {

            'name' => [
                'required',
                'string',
                'min:2',
                'max:255',
            ],

            'date_of_birth' => [
                'required',
                'date_format:Y-m-d',
                'before:' . now('Africa/Accra')
                    ->toDateString(),
            ],

            'gender' => [
                'required',
                Rule::in([
                    'male',
                    'female',
                    'prefer_not_to_say',
                ]),
            ],

            'residential_address' => [
                'required',
                'string',
                'max:1000',
            ],

            'digital_address' => [
                'required',
                'string',
                'max:100',
            ],

            'city' => [
                'required',
                'string',
                'max:100',
            ],

            'region' => [
                'required',
                Rule::in(self::REGIONS),
            ],

            default => throw ValidationException::withMessages([
                'field' => 'Unsupported correction field.',
            ]),
        };

        return Validator::make([
            'proposed_value' => trim($value),
        ], [
            'proposed_value' => $rules,
        ])->validate()['proposed_value'];
    }

    /**
     * Apply an approved correction and reset KYC.
     *
     * Must be called inside the review transaction.
     */
    private function applyCorrection(
        User $customer,
        CustomerProfile $profile,
        string $field,
        string $value
    ): void {

        if ($field === 'name') {

            $customer->forceFill([
                'name' => $value,
            ])->save();

        } else {

            $profile->setAttribute(
                $field,
                $value
            );
        }

        // Preserve previous KYC documents and reviews.
        // Reset only the current verification state.

        $profile->forceFill([
            'kyc_status' => 'unverified',

            'kyc_submission_id' => null,

            'kyc_submitted_at' => null,

            'kyc_verified_at' => null,

            'kyc_verified_by' => null,

            'kyc_consented_at' => null,

            'kyc_rejection_reason' => null,
        ])->save();
    }
}
