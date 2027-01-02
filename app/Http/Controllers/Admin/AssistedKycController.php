<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AssistedKycSubmission;
use App\Models\User;
use App\Services\KycSubmissionService;
use Illuminate\Http\Request;

class AssistedKycController extends Controller
{
    public function create(Request $request, User $customer, KycSubmissionService $service)
    {
        $service->assertRecorder($request->user());
        $service->assertCustomer($customer, true);
        $profile = $customer->customerProfile()->firstOrFail();
        $canSubmit = $service->canSubmit($profile);
        $assisted = $profile->kyc_submission_id
            ? AssistedKycSubmission::query()->where('customer_profile_id', $profile->id)
                ->find($profile->kyc_submission_id)
            : null;
        return response()->view('admin.onboarding.kyc', compact('customer', 'profile', 'canSubmit', 'assisted'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, User $customer, KycSubmissionService $service)
    {
        $service->submit($request, $customer, true);
        return redirect()->route('admin.onboarding.show', $customer)
            ->with('success', 'KYC submitted on behalf of the customer. An independent authorized officer must review it.');
    }
}
