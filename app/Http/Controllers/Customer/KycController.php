<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\KycDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\File;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class KycController extends Controller
{
    //
    public function show(Request $request): View
    {
        $profile = $request->user()->customerProfile;

        return view('customer.kyc.show', compact('profile'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ghana_card_number' => [
                'required',
                'string',
                'regex:/^GHA-\d{9}-\d$/',
            ],
            'ghana_card_front' => [
                'required',
                File::types(['jpg', 'jpeg', 'png'])
                    ->max('5mb'),
            ],
            'ghana_card_back' => [
                'required',
                File::types(['jpg', 'jpeg', 'png'])
                    ->max('5mb'),
            ],
            'consent' => ['accepted'],
        ]);

        $user = $request->user();
        $submissionId = (string) Str::uuid();
        $storedFiles = [];

        try {
            DB::transaction(function () use (
                $user,
                $request,
                $validated,
                $submissionId,
                &$storedFiles
            ) {
                $profile = $user->customerProfile()
                    ->lockForUpdate()
                    ->firstOrFail();
                    
                if (
                    $profile->correctionRequests()
                        ->where('status', 'pending')
                        ->exists()
                ) {

                    throw ValidationException::withMessages([
                        'kyc' =>
                            'You have a profile correction request '
                            . 'awaiting review. Please wait until '
                            . 'the request has been completed.',
                    ]);
                }


                if (!in_array(
                    $profile->kyc_status,
                    ['unverified', 'rejected'],
                    true
                )) {
                    throw ValidationException::withMessages([
                        'kyc' => 'This KYC submission cannot be changed while under review or already verified.',
                    ]);
                }

                $documents = [
                    'ghana_card_front',
                    'ghana_card_back',
                ];

                foreach ($documents as $type) {
                    $file = $request->file($type);

                    $path = $file->store(
                        "kyc/{$profile->id}/{$submissionId}",
                        'local'
                    );

                    if ($path === false) {
                        throw new \RuntimeException(
                            'Unable to securely store the document.'
                        );
                    }

                    $storedFiles[] = $path;

                    KycDocument::create([
                        'customer_profile_id' => $profile->id,
                        'submission_id' => $submissionId,
                        'document_type' => $type,
                        'storage_disk' => 'local',
                        'storage_path' => $path,
                        'mime_type' => $file->getMimeType(),
                        'file_size' => $file->getSize(),
                        'sha256' => hash_file(
                            'sha256',
                            $file->getRealPath()
                        ),
                    ]);
                }

                $profile->forceFill([
                    'ghana_card_number' =>
                        strtoupper($validated['ghana_card_number']),
                    'kyc_submission_id' => $submissionId,
                    'kyc_status' => 'pending',
                    'kyc_submitted_at' => now(),
                    'kyc_consented_at' => now(),
                    'kyc_verified_at' => null,
                    'kyc_verified_by' => null,
                    'kyc_rejection_reason' => null,
                ])->save();
            });
        } catch (\Throwable $exception) {
            foreach ($storedFiles as $path) {
                Storage::disk('local')->delete($path);
            }

            throw $exception;
        }

        return redirect()
            ->route('customer.kyc.show')
            ->with(
                'success',
                'Your KYC information has been submitted for review.'
            );
    }

}
