<?php

namespace App\Services;

use App\Models\AdminAuditLog;
use App\Models\AssistedKycSubmission;
use App\Models\CustomerProfile;
use App\Models\KycDocument;
use App\Models\User;
use App\Support\StaffAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;

class KycSubmissionService
{
    public const AUTHORIZATION_VERSION = 'assisted-kyc-v1';
    public const AUTHORIZATION_TYPE = 'customer_authorization';

    public function assertRecorder(User $actor): void
    {
        abort_unless((StaffAccess::isOwner($actor) || StaffAccess::isOperator($actor))
            && $actor->is_active && $actor->hasVerifiedEmail() && !$actor->must_change_password
            && $actor->can('customers.onboard') && $actor->can('kyc.submit-assisted'), 403);
    }

    public function assertCustomer(User $customer, bool $assisted): void
    {
        abort_unless($customer->hasRole('customer') && !$customer->hasAnyRole(['admin', 'staff'])
            && $customer->staff_access_version === null, 404);
        abort_unless($customer->is_active, 403, 'Customer account is disabled.');
        if ($assisted) {
            abort_unless(in_array($customer->account_status, ['pending', 'approved'], true), 422,
                'This customer account is not eligible for assisted KYC.');
        } else {
            abort_unless($customer->hasVerifiedEmail() && !$customer->must_change_password, 403);
        }
    }

    public function canSubmit(CustomerProfile $profile): bool
    {
        return in_array($profile->kyc_status, ['unverified', 'rejected'], true)
            && !$profile->correctionRequests()->where('status', 'pending')->exists();
    }

    public function submit(Request $request, User $customer, bool $assisted = false): string
    {
        $actor = $request->user();
        abort_unless($actor, 403);
        if ($assisted) {
            $this->assertRecorder($actor);
        } else {
            abort_unless((int) $actor->id === (int) $customer->id, 404);
        }
        $this->assertCustomer($customer, $assisted);

        $rules = [
            'ghana_card_number' => ['required', 'string', 'regex:/^GHA-\d{9}-\d$/D'],
            'ghana_card_front' => ['required', 'image', File::types(['jpg', 'jpeg', 'png'])->max('5mb')],
            'ghana_card_back' => ['required', 'image', File::types(['jpg', 'jpeg', 'png'])->max('5mb')],
            'consent' => ['accepted'],
        ];
        if ($assisted) {
            $rules['kyc_authorization'] = ['required', 'image', File::types(['jpg', 'jpeg', 'png'])->max('5mb')];
        }

        $number = $request->input('ghana_card_number');
        if (is_string($number)) {
            $request->merge(['ghana_card_number' => strtoupper(trim($number))]);
        }
        $validated = $request->validate($rules);

        $types = ['ghana_card_front' => 'ghana_card_front', 'ghana_card_back' => 'ghana_card_back'];
        if ($assisted) $types['kyc_authorization'] = self::AUTHORIZATION_TYPE;
        $hashes = [];
        foreach ($types as $field => $type) {
            $hash = hash_file('sha256', $request->file($field)->getRealPath());
            if (!is_string($hash)) {
                throw ValidationException::withMessages([$field => 'The uploaded file could not be read.']);
            }
            if (in_array($hash, $hashes, true)) {
                throw ValidationException::withMessages([$field => 'Upload a different image for each required document.']);
            }
            $hashes[$field] = $hash;
        }

        $submissionId = (string) Str::uuid();
        $storedFiles = [];
        $disk = Storage::disk('local'); // Existing private KYC disk; never public.
        try {
            // No automatic transaction retry: external filesystem writes must not be repeated after a deadlock.
            DB::transaction(function () use ($request, $customer, $actor, $assisted, $validated, $types, $hashes, $submissionId, $disk, &$storedFiles) {
                if ($assisted) {
                    $lockedActor = User::query()->lockForUpdate()->findOrFail($actor->id);
                    $this->assertRecorder($lockedActor);
                }
                $lockedCustomer = User::query()->lockForUpdate()->findOrFail($customer->id);
                $this->assertCustomer($lockedCustomer, $assisted);
                $profile = $lockedCustomer->customerProfile()->lockForUpdate()->firstOrFail();
                if (!$this->canSubmit($profile)) {
                    throw ValidationException::withMessages(['kyc' => 'This KYC submission cannot be changed while pending or verified, or while a profile correction is awaiting review.']);
                }
                $authorization = null;
                foreach ($types as $field => $type) {
                    $file = $request->file($field);
                    $path = $file->store("kyc/{$profile->id}/{$submissionId}", 'local');
                    if ($path === false) {
                        throw new \RuntimeException('Unable to securely store the identity document.');
                    }
                    $storedFiles[] = $path;
                    $document = KycDocument::create([
                        'customer_profile_id' => $profile->id, 'submission_id' => $submissionId,
                        'document_type' => $type, 'storage_disk' => 'local', 'storage_path' => $path,
                        'mime_type' => $file->getMimeType(), 'file_size' => $file->getSize(), 'sha256' => $hashes[$field],
                    ]);
                    if ($type === self::AUTHORIZATION_TYPE) $authorization = $document;
                }

                $oldStatus = $profile->kyc_status;
                $recordedAt = now();
                $profile->forceFill([
                    'ghana_card_number' => $validated['ghana_card_number'],
                    'kyc_submission_id' => $submissionId,
                    'kyc_status' => 'pending', 'kyc_submitted_at' => $recordedAt,
                    'kyc_consented_at' => $recordedAt, 'kyc_verified_at' => null,
                    'kyc_verified_by' => null, 'kyc_rejection_reason' => null,
                ])->save();

                if ($assisted) {
                    $record = new AssistedKycSubmission();
                    $record->forceFill([
                        'submission_id' => $submissionId, 'customer_profile_id' => $profile->id,
                        'recorded_by' => $actor->id, 'authorization_document_id' => $authorization->id,
                        'authorization_version' => self::AUTHORIZATION_VERSION,
                        'authorization_recorded_at' => $recordedAt,
                    ])->save();

                    AdminAuditLog::create([
                        'actor_id' => $actor->id, 'subject_user_id' => $lockedCustomer->id,
                        'action' => 'customer.kyc.assisted_submitted', 'entity_type' => 'customer_profile',
                        'entity_id' => $profile->id, 'old_values' => ['status' => $oldStatus],
                        'new_values' => ['status' => 'pending', 'submission_id' => $submissionId,
                            'authorization_version' => self::AUTHORIZATION_VERSION],
                        'ip_address' => $request->ip(), 'user_agent' => substr($request->userAgent() ?? '', 0, 1000),
                    ]);
                }
            });
        } catch (\Throwable $exception) {
            foreach ($storedFiles as $path) {
                try {
                    if (!$disk->delete($path)) {
                        report(new \RuntimeException('Private KYC upload cleanup failed; inspect the failed submission storage.'));
                    }
                } catch (\Throwable $cleanupException) {
                    report($cleanupException);
                }
            }
            throw $exception;
        }
        return $submissionId;
    }
}
