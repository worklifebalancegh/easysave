<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\AssistedKycSubmission;
use App\Services\KycSubmissionService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;

class KycController extends Controller
{
    public function show(Request $request)
    {
        $profile = $request->user()->customerProfile;
        $assisted = $profile?->kyc_submission_id
            ? AssistedKycSubmission::query()->where('customer_profile_id', $profile->id)
                ->whereKey($profile->kyc_submission_id)->exists()
            : false;
        return response()->view('customer.kyc.show', compact('profile', 'assisted'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, KycSubmissionService $service): RedirectResponse
    {
        $service->submit($request, $request->user());
        return redirect()->route('customer.kyc.show')
            ->with('success', 'Your KYC information has been submitted for review.');
    }
}
