<?php

namespace App\Services;

use App\Models\AccountReview;
use App\Models\AdminAuditLog;
use App\Models\CustomerProfile;
use App\Models\KycReview;
use App\Models\User;
use App\Notifications\CustomerReviewNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerReviewService
{
    public function reviewAccount(
        User $customer,
        User $reviewer,
        string $decision,
        ?string $reason = null
    ): void {
        $reviewer->hasPermissionTo(
            $decision === 'approved'
                ? 'customers.approve'
                : 'customers.reject'
        ) || abort(403);

        if (!in_array($decision, ['approved', 'rejected'], true)) {
            throw ValidationException::withMessages([
                'decision' => 'Invalid account decision.',
            ]);
        }

        if ($decision === 'rejected' && blank($reason)) {
            throw ValidationException::withMessages([
                'reason' => 'A rejection reason is required.',
            ]);
        }

        DB::transaction(function () use (
            $customer, $reviewer, $decision, $reason
        ) {
            $locked = User::query()
                ->lockForUpdate()
                ->findOrFail($customer->id);

            abort_unless(
                $locked->hasRole('customer')
                && !$locked->hasRole('admin'),
                403
            );

            abort_unless(
                $locked->account_status === 'pending',
                409,
                'This account is no longer pending.'
            );

            abort_unless(
                $locked->customerProfile()->exists(),
                422,
                'Customer onboarding is incomplete.'
            );

            $oldStatus = $locked->account_status;

            $locked->forceFill([
                'account_status' => $decision,
                'account_approved_at' =>
                    $decision === 'approved' ? now() : null,
                'account_approved_by' =>
                    $decision === 'approved' ? $reviewer->id : null,
            ])->save();

            AccountReview::create([
                'user_id' => $locked->id,
                'reviewed_by' => $reviewer->id,
                'previous_status' => $oldStatus,
                'new_status' => $decision,
                'reason' => $reason,
            ]);

            $this->audit(
                $reviewer,
                $locked,
                'customer.account.reviewed',
                'user',
                $locked->id,
                $oldStatus,
                $decision
            );

            $locked->notify(new CustomerReviewNotification(
                'account',
                $decision,
                $reason
            ));
        }, 3);
    }

    public function reviewKyc(
        User $customer,
        User $reviewer,
        string $submissionId,
        string $decision,
        ?string $reason = null
    ): void {
        abort_unless($reviewer->can('kyc.review'), 403);

        if (!in_array($decision, ['verified', 'rejected'], true)) {
            throw ValidationException::withMessages([
                'decision' => 'Invalid KYC decision.',
            ]);
        }

        if ($decision === 'rejected' && blank($reason)) {
            throw ValidationException::withMessages([
                'reason' => 'A rejection reason is required.',
            ]);
        }

        DB::transaction(function () use (
            $customer, $reviewer, $submissionId,
            $decision, $reason
        ) {
            $lockedCustomer = User::query()
                ->lockForUpdate()
                ->findOrFail($customer->id);

            abort_unless(
                $lockedCustomer->hasRole('customer')
                && !$lockedCustomer->hasRole('admin'),
                403
            );

            $profile = CustomerProfile::query()
                ->where('user_id', $lockedCustomer->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                $profile->kyc_status === 'pending'
                && $profile->kyc_submission_id === $submissionId,
                409,
                'The KYC submission is no longer pending.'
            );

            $documentTypes = $profile->kycDocuments()
                ->where('submission_id', $submissionId)
                ->pluck('document_type')
                ->all();

            abort_unless(
                in_array('ghana_card_front', $documentTypes, true)
                && in_array('ghana_card_back', $documentTypes, true),
                422,
                'Required KYC documents are missing.'
            );

            $oldStatus = $profile->kyc_status;
            $verified = $decision === 'verified';

            $profile->forceFill([
                'kyc_status' => $decision,
                'kyc_verified_at' => $verified ? now() : null,
                'kyc_verified_by' =>
                    $verified ? $reviewer->id : null,
                'kyc_rejection_reason' =>
                    $verified ? null : $reason,
            ])->save();

            KycReview::create([
                'customer_profile_id' => $profile->id,
                'reviewed_by' => $reviewer->id,
                'submission_id' => $submissionId,
                'previous_status' => $oldStatus,
                'new_status' => $decision,
                'reason' => $reason,
            ]);

            $this->audit(
                $reviewer,
                $lockedCustomer,
                'customer.kyc.reviewed',
                'customer_profile',
                $profile->id,
                $oldStatus,
                $decision
            );

            $lockedCustomer->notify(
                new CustomerReviewNotification(
                    'kyc',
                    $decision,
                    $reason
                )
            );
        }, 3);
    }

    private function audit(
        User $actor,
        User $subject,
        string $action,
        string $entityType,
        int $entityId,
        string $oldStatus,
        string $newStatus
    ): void {
        AdminAuditLog::create([
            'actor_id' => $actor->id,
            'subject_user_id' => $subject->id,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'old_values' => ['status' => $oldStatus],
            'new_values' => ['status' => $newStatus],
            'request_id' => request()->attributes->get('request_id'),
            'ip_address' => request()->ip(),
            'user_agent' => substr(
                request()->userAgent() ?? '',
                0,
                1000
            ),
        ]);
    }
}
