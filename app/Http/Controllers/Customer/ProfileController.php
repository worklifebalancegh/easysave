<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the customer account overview.
     */
    public function index(Request $request): View
    {
        $customer = $request->user();

        $profile = $customer->customerProfile()
            ->firstOrFail();

        return view(
            'customer.account.index',
            compact('customer', 'profile')
        );
    }

    /**
     * Display the personal information page.
     */
    public function show(Request $request): View
    {
        $customer = $request->user();

        $profile = $customer->customerProfile()
            ->firstOrFail();

        return view(
            'customer.account.profile',
            compact('customer', 'profile')
        );
    }

    /**
     * Update permitted customer profile information.
     */
    public function update(
        Request $request
    ): RedirectResponse {


        abort_if(
            $request->user()->account_status === 'suspended'
            || !$request->user()->is_active,
            403,
            'Your account is currently restricted.'
        );

        DB::transaction(function () use ($request) {

            $profile = $request->user()
                ->customerProfile()
                ->lockForUpdate()
                ->firstOrFail();



            $identityFields = [
                'date_of_birth',
                'gender',
                'residential_address',
                'digital_address',
                'city',
                'region',
            ];

            $hasPendingCorrection = $profile
                ->correctionRequests()
                ->where('status', 'pending')
                ->exists();

            if ($hasPendingCorrection) {

                foreach ($identityFields as $field) {

                    if (
                        $request->exists($field)
                    ) {

                        throw ValidationException::withMessages([
                            $field =>
                                'Your personal information cannot '
                                . 'be changed while a profile correction '
                                . 'request is awaiting review.',
                        ]);
                    }
                }
            }


            /*
             * Fields that customers cannot update
             * through this endpoint.
             */

            $protectedFields = [
                'user_id',
                'name',
                'email',
                'phone',
                'ghana_card_number',
                'kyc_status',
                'kyc_verified_at',
                'kyc_verified_by',
                'kyc_submitted_at',
                'kyc_submission_id',
                'kyc_consented_at',
                'kyc_rejection_reason',
                'account_status',
                'account_approved_at',
                'account_approved_by',
                'is_active',
            ];

            foreach ($protectedFields as $field) {

                if ($request->exists($field)) {

                    throw ValidationException::withMessages([
                        $field =>
                            'This information cannot be '
                            . 'changed through your profile.',
                    ]);
                }
            }

            /*
             * Information customers may update directly.
             */

            $rules = [
                'occupation' => [
                    'nullable',
                    'string',
                    'max:150',
                ],

                'emergency_contact_name' => [
                    'nullable',
                    'required_with:emergency_contact_phone',
                    'string',
                    'max:150',
                ],

                'emergency_contact_phone' => [
                    'nullable',
                    'required_with:emergency_contact_name',
                    'string',
                    'max:20',
                    'regex:/^(?:0\d{9}|\+?233\d{9})$/',
                ],
            ];

            /*
             * Identity and residential information
             * must remain unchanged during KYC review
             * and after successful verification.
             */

            if ($profile->canEditPersonalInformation()) {

                $rules = array_merge($rules, [

                    'date_of_birth' => [
                        'nullable',
                        'date_format:Y-m-d',
                        'before:today',
                    ],

                    'gender' => [
                        'nullable',
                        Rule::in([
                            'male',
                            'female',
                            'prefer_not_to_say',
                        ]),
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

                ]);

            } else {

                foreach ($identityFields as $field) {

                    if ($request->exists($field)) {

                        throw ValidationException::withMessages([
                            $field =>
                                'Please contact support to '
                                . 'request a correction to '
                                . 'your verified information.',
                        ]);
                    }
                }
            }

            $validated = $request->validate($rules);

            /*
             * Normalize emergency contact phone
             * to Ghana's international format.
             */

            if (!empty(
                $validated['emergency_contact_phone']
            )) {

                $phone = $validated[
                    'emergency_contact_phone'
                ];

                if (str_starts_with($phone, '0')) {

                    $phone = '+233' . substr($phone, 1);

                } elseif (
                    str_starts_with($phone, '233')
                ) {

                    $phone = '+' . $phone;
                }

                $validated['emergency_contact_phone']
                    = $phone;
            }

            /*
             * Save only validated, permitted fields.
             */

            $profile->fill($validated);

            if ($profile->isDirty()) {
                $profile->save();
            }

        }, 3);

        return redirect()
            ->route('customer.profile.show')
            ->with(
                'success',
                'Your personal information has been '
                . 'updated successfully.'
            );
    }
}
