<?php

namespace App\Http\Controllers\Consumer;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Illuminate\Validation\Rule;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OnboardingController extends Controller
{
    //
    /**
     * Display the customer profile onboarding form.
     */
    public function create(): View|RedirectResponse
    {
        $user = auth()->user();

        // Customers who already have a profile should not repeat onboarding.
        if ($user->customerProfile()->exists()) {
            return redirect()->route('dashboard');
        }

        return view('consumer.onboarding.profile');
    }

    /**
     * Save the customer's profile.
     */
    public function store(Request $request): RedirectResponse
    {

       abort_unless(
            $request->user()->hasRole('customer'),
            403
        );

        $validated = $request->validate([
            'date_of_birth' => [
                'nullable',
                'date',
                'before:today',
            ],

            'gender' => [
                'nullable',
                Rule::in(['male', 'female', 'prefer_not_to_say']),
            ],

            'occupation' => [
                'nullable',
                'string',
                'max:150',
            ],

            'residential_address' => [
                'required',
                'string',
                'max:1000',
            ],

            'digital_address' => [
                'nullable',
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
                'string',
                'max:100',
            ],

            'emergency_contact_name' => [
                'nullable',
                'string',
                'max:150',
            ],

            'emergency_contact_phone' => [
                'nullable',
                'string',
                'max:20',
                'regex:/^[0-9+\s()-]{7,20}$/',
            ],
        ]);

        // Create or update the authenticated user's profile.

        DB::transaction(function () use (
            $request,
            $validated
        ) {

            $user = User::query()
                ->lockForUpdate()
                ->findOrFail($request->user()->id);

            if ($user->customerProfile()->exists()) {

                throw ValidationException::withMessages([
                    'profile' =>
                        'Your customer profile already exists. '
                        . 'Please use your account settings '
                        . 'to update your information.',
                ]);
            }

            $user->customerProfile()->create($validated);

        }, 3);

        return redirect()
            ->route('dashboard')
            ->with('success', 'Your customer profile has been completed successfully. Welcome to EasySaveGH!');
    }


}
