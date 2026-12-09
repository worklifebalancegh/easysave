<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class NextOfKinController extends Controller
{
    //
    public function edit(Request $request): View
    {
        $profile = $request->user()
            ->customerProfile()
            ->firstOrFail();

        $relationships = config(
            'beneficiaries.relationships'
        );

        return view(
            'customer.account.next-of-kin',
            compact('profile', 'relationships')
        );
    }

    public function update(
        Request $request
    ): RedirectResponse {

        $data = $request->validate([
            'full_name' => [
                'required',
                'string',
                'min:2',
                'max:150',
            ],

            'relationship' => [
                'required',
                Rule::in(array_keys(
                    config('beneficiaries.relationships')
                )),
            ],

            'phone_number' => [
                'required',
                'string',
                'regex:/^(?:0|\+233|233)[0-9]{9}$/D',
            ],

            'address' => [
                'nullable',
                'string',
                'max:500',
            ],

            'confirm' => [
                'required',
                'accepted',
            ],
        ]);

        DB::transaction(function () use (
            $request,
            $data
        ) {

            $user = User::query()
                ->lockForUpdate()
                ->findOrFail($request->user()->id);

            abort_unless(
                $user->hasRole('customer')
                && $user->is_active
                && $user->account_status !== 'suspended',
                403
            );

            $profile = $user->customerProfile()
                ->lockForUpdate()
                ->firstOrFail();

            $phone = ltrim(
                $data['phone_number'],
                '+'
            );

            if (str_starts_with($phone, '0')) {
                $phone = '233' . substr($phone, 1);
            }

            $profile->forceFill([
                'emergency_contact_name' =>
                    trim($data['full_name']),

                'emergency_contact_phone' => $phone,

                'next_of_kin_relationship' =>
                    $data['relationship'],

                'next_of_kin_address' =>
                    $data['address'] ?? null,

                'next_of_kin_updated_at' => now(),

            ])->save();

        }, 3);

        return redirect()
            ->route('customer.next-of-kin.edit')
            ->with(
                'success',
                'Your next of kin information '
                . 'has been updated successfully.'
            );
    }
    
}
