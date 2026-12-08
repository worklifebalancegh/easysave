<?php

namespace App\Services;

use App\Models\AdminAuditLog;
use App\Models\SavingsChallenge;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use App\Enums\SavingsChallengeStatus as Status;
use Illuminate\Validation\ValidationException;

class SavingsActivationService
{
    public function activate(
        SavingsChallenge $challenge,
        User $admin
    ): void {
        abort_unless($admin->can('savings-challenges.activate'), 403);

        DB::transaction(function () use ($challenge, $admin) {
            $locked = SavingsChallenge::query()
                ->lockForUpdate()
                ->findOrFail($challenge->id);

            abort_unless(
                $locked->status === 'pending',
                409,
                'Only pending challenges can be activated.'
            );

            abort_if(
                $locked->start_date->startOfDay()->isBefore(
                    now()->startOfDay()
                ),
                409,
                'The first contribution date has passed. A new challenge is required.'
            );

            $locked->load([
                'user.customerProfile',
                'acceptance.agreement',
                'schedules',
            ]);

            abort_unless(
                $locked->user->account_status === 'approved'
                && $locked->user->customerProfile?->kyc_status === 'verified',
                422,
                'Customer is not eligible.'
            );

            abort_unless(
                $locked->acceptance !== null,
                422,
                'Customer agreement acceptance is missing.'
            );

            $agreement = $locked->acceptance->agreement;

            abort_unless(
                $agreement !== null
                && hash_equals(
                    $agreement->content_hash,
                    $locked->acceptance->agreement_hash
                )
                && hash_equals(
                    hash('sha256', $agreement->content),
                    $agreement->content_hash
                ),
                422,
                'Agreement integrity check failed.'
            );

            $hash = app(SavingsScheduleFingerprint::class)
                ->fromStored($locked->schedules);

            abort_unless(
                hash_equals($locked->schedule_hash, $hash)
                && hash_equals(
                    $locked->acceptance->schedule_hash,
                    $hash
                ),
                422,
                'Schedule integrity check failed.'
            );

            $locked->forceFill([
                'status' => 'active',
                'activated_at' => now(),
                'activated_by' => $admin->id,
                'activation_reviewed_at' => now(),
                'activation_rejection_reason' => null,
            ])->save();

            AdminAuditLog::create([
                'actor_id' => $admin->id,
                'subject_user_id' => $locked->user_id,
                'action' => 'savings.challenge.activated',
                'entity_type' => 'savings_challenge',
                'entity_id' => $locked->id,
                'old_values' => ['status' => 'pending'],
                'new_values' => ['status' => 'active'],
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);
        }, 3);
    }

    public function reject(
        SavingsChallenge $challenge,
        User $admin,
        string $reason
    ): void {
        abort_unless($admin->can('savings-challenges.reject'), 403);

        DB::transaction(function () use ($challenge, $admin, $reason) {
            $locked = SavingsChallenge::query()
                ->lockForUpdate()
                ->findOrFail($challenge->id);

            abort_unless(
                $locked->status === 'pending',
                409
            );

            $locked->forceFill([
                'status' => 'rejected',
                'activation_reviewed_at' => now(),
                'activation_rejection_reason' => $reason,
            ])->save();

            AdminAuditLog::create([
                'actor_id' => $admin->id,
                'subject_user_id' => $locked->user_id,
                'action' => 'savings.challenge.rejected',
                'entity_type' => 'savings_challenge',
                'entity_id' => $locked->id,
                'old_values' => ['status' => 'pending'],
                'new_values' => ['status' => 'rejected'],
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);
        }, 3);
    }

    public function approveEnrollment(
        SavingsChallenge $challenge,
        User $admin
    ): SavingsChallenge {
        abort_unless(
            $admin->can('savings-challenges.activate'),
            403
        );

        return DB::transaction(function () use ($challenge, $admin) {
            $challenge = SavingsChallenge::query()
                ->lockForUpdate()
                ->findOrFail($challenge->id);

            if ($challenge->status !== Status::Pending) {
                throw ValidationException::withMessages([
                    'challenge' => 'Only pending enrollments can be approved.',
                ]);
            }

            abort_if(
                $challenge->start_date->startOfDay()->isBefore(
                    now()->startOfDay()
                ),
                409,
                'The first contribution date has passed. A new challenge is required.'
            );

            $customer = User::query()
                ->with('customerProfile')
                ->lockForUpdate()
                ->findOrFail($challenge->user_id);

            abort_unless(
                $customer->account_status === 'approved'
                && $customer->customerProfile?->kyc_status === 'verified',
                422,
                'Customer is not eligible.'
            );

            $challenge->load([
                'acceptance.agreement',
                'schedules',
            ]);

            abort_unless(
                $challenge->acceptance !== null,
                422,
                'Customer agreement acceptance is missing.'
            );

            $agreement = $challenge->acceptance->agreement;

            abort_unless(
                $agreement !== null
                && hash_equals(
                    $agreement->content_hash,
                    $challenge->acceptance->agreement_hash
                )
                && hash_equals(
                    hash('sha256', $agreement->content),
                    $agreement->content_hash
                ),
                422,
                'Agreement integrity check failed.'
            );

            $hash = app(SavingsScheduleFingerprint::class)
                ->fromStored($challenge->schedules);

            abort_unless(
                hash_equals($challenge->schedule_hash, $hash)
                && hash_equals(
                    $challenge->acceptance->schedule_hash,
                    $hash
                ),
                422,
                'Schedule integrity check failed.'
            );

            $challenge->forceFill([
                'status' => Status::PendingPayment,
                'enrollment_approved_by' => $admin->id,
                'enrollment_approved_at' => now(),
                'activation_reviewed_at' => now(),
                'activation_rejection_reason' => null,
            ])->save();

            AdminAuditLog::create([
                'actor_id' => $admin->id,
                'subject_user_id' => $challenge->user_id,
                'action' => 'savings.challenge.enrollment_approved',
                'entity_type' => 'savings_challenge',
                'entity_id' => $challenge->id,
                'old_values' => ['status' => Status::Pending->value],
                'new_values' => ['status' => Status::PendingPayment->value],
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);

            return $challenge;
        }, 3);
    }


}
