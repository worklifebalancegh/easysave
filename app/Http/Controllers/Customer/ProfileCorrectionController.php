<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\ProfileCorrectionRequest;
use App\Services\ProfileCorrectionService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProfileCorrectionController extends Controller
{
    //
    public function index(Request $request): View
    {
        $corrections = $request->user()
            ->profileCorrectionRequests()
            ->latest()
            ->paginate(10);

        return view(
            'customer.account.corrections.index',
            compact('corrections')
        );
    }

    public function create(Request $request): View
    {
        $customer = $request->user();

        $profile = $customer->customerProfile()
            ->firstOrFail();

        $fields =
            ProfileCorrectionRequest::supportedFields();

        $regions = ProfileCorrectionService::REGIONS;

        $hasPendingRequest = $customer
            ->profileCorrectionRequests()
            ->where('status', 'pending')
            ->exists();

        return view(
            'customer.account.corrections.create',
            compact(
                'customer',
                'profile',
                'fields',
                'regions',
                'hasPendingRequest'
            )
        );
    }

    public function store(
        Request $request,
        ProfileCorrectionService $service
    ): RedirectResponse {

        $data = $request->validate([
            'field' => [
                'required',
                Rule::in(array_keys(
                    ProfileCorrectionRequest::supportedFields()
                )),
            ],

            'proposed_value' => [
                'required',
                'string',
                'max:1000',
            ],

            'reason' => [
                'required',
                'string',
                'min:20',
                'max:1000',
            ],

            'acknowledge' => [
                'required',
                'accepted',
            ],
        ]);

        $service->submit(
            $request->user(),
            $data['field'],
            $data['proposed_value'],
            $data['reason']
        );

        return redirect()
            ->route('customer.corrections.index')
            ->with(
                'success',
                'Your profile correction request has '
                . 'been submitted for review.'
            );
    }
    
}
