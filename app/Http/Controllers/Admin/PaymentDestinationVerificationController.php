<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PaymentDestination;
use App\Models\PaymentDestinationReview;
use App\Models\PaymentDestinationChange;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;


class PaymentDestinationVerificationController extends Controller
{
    //
    public function evidence(PaymentDestination $destination)
    {
        $path = $destination->ownership_evidence_path;

        abort_unless(
            $path && Storage::disk('local')->exists($path),
            404
        );

        return Storage::disk('local')->download(
            $path,
            'account-evidence-' . $destination->id . '.' .
                pathinfo($path, PATHINFO_EXTENSION),
            [
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
    }

    public function verify(
        Request $request,
        PaymentDestination $destination
    ) {
        $data = $request->validate([
            'verification_note' => [
                'required', 'string', 'min:20', 'max:2000',
            ],
        ]);

        DB::transaction(function () use (
            $destination, $request, $data
        ) {
            $destination = PaymentDestination::query()
                ->lockForUpdate()
                ->findOrFail($destination->id);

            abort_unless(
                $destination->verification_status === 'pending',
                409
            );

            abort_if(
                !$destination->created_by ||
                $destination->created_by === $request->user()->id,
                403,
                'Independent verification is required.'
            );

            $path = $destination->ownership_evidence_path;

            abort_unless(
                $path && Storage::disk('local')->exists($path),
                422,
                'Ownership evidence is missing.'
            );

            $hash = hash_file(
                'sha256',
                Storage::disk('local')->path($path)
            );

            abort_unless(
                hash_equals(
                    $destination->ownership_evidence_sha256,
                    $hash
                ),
                422,
                'Ownership evidence integrity check failed.'
            );

            // The reviewer must independently check the original
            // provider record before performing this action.

            $destination->forceFill([
                'verification_status' => 'verified',
                'verified_by' => $request->user()->id,
                'verified_at' => now(),
                'verification_note' => $data['verification_note'],
            ])->save();

            $review = new PaymentDestinationReview();

            $review->forceFill([
                'payment_destination_id' => $destination->id,
                'reviewed_by' => $request->user()->id,
                'decision' => 'verified',
                'verification_note' => $data['verification_note'],
                'evidence_sha256' => $hash,
            ])->save();

            $change = new PaymentDestinationChange();

            $change->forceFill([
                'payment_destination_id' => $destination->id,
                'changed_by' => $request->user()->id,
                'action' => 'verified',
                'old_values' => [
                    'verification_status' => 'pending',
                ],
                'new_values' => [
                    'verification_status' => 'verified',
                ],
            ])->save();
        });

        return back()->with(
            'success',
            'Receiving account verified successfully. '
            . 'Register and verify its linked external financial '
            . 'account under Finance > External Accounts '
            . 'before activating it for customer payments.'
        );
    }

}
