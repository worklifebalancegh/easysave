<?php

namespace App\Services;

use App\Models\AccountReview;
use App\Models\AdminAuditLog;
use App\Models\AssistedKycSubmission;
use App\Models\KycDocument;
use Illuminate\Support\Facades\Storage;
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
        abort_unless($reviewer->can('kyc.review') && $reviewer->can('kyc.documents.view'), 403);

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

            $assisted = AssistedKycSubmission::query()->find($submissionId);
            if ($assisted) {
                abort_unless((int) $assisted->customer_profile_id === (int) $profile->id, 409,
                    'Assisted submission attribution does not match the customer.');
                abort_if((int) $assisted->recorded_by === (int) $reviewer->id, 403,
                    'The officer who recorded this KYC submission cannot review it.');
            }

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

            if ($assisted && $decision === 'verified') {
                $documents = $profile->kycDocuments()->where('submission_id', $submissionId)->get();
                $authorization = $documents->firstWhere('id', $assisted->authorization_document_id);
                abort_unless($authorization && $authorization->document_type === KycSubmissionService::AUTHORIZATION_TYPE
                    && $assisted->authorization_recorded_at !== null
                    && $assisted->authorization_version === KycSubmissionService::AUTHORIZATION_VERSION,
                    422, 'The customer authorization evidence is missing or invalid.');
                foreach (['ghana_card_front', 'ghana_card_back', KycSubmissionService::AUTHORIZATION_TYPE] as $type) {
                    $matching = $documents->where('document_type', $type);
                    abort_unless($matching->count() === 1, 422, 'Required KYC evidence is incomplete or duplicated.');
                    $this->assertDocumentIntegrity($matching->first());
                }
            }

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

    private function assertDocumentIntegrity(KycDocument $document): void
    {
        abort_unless($document->storage_disk === 'local'
            && str_starts_with($document->storage_path, 'kyc/'), 422, 'KYC evidence is not on the expected private storage.');
        try {
            $stream = Storage::disk('local')->readStream($document->storage_path);
            if (!is_resource($stream)) {
                throw new \RuntimeException('Document unavailable.');
            }
            try {
                $hash = hash_init('sha256');
                $bytes = hash_update_stream($hash, $stream);
                $digest = hash_final($hash);
            } finally {
                fclose($stream);
            }
        } catch (\Throwable) {
            throw ValidationException::withMessages(['kyc' => 'KYC evidence could not be read. Reject and request a fresh submission if necessary.']);
        }
        abort_unless($bytes === (int) $document->file_size
            && hash_equals((string) $document->sha256, $digest), 422, 'KYC evidence integrity check failed.');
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
