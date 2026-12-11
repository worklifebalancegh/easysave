<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Services\Communication\CommunicationPreferenceService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CommunicationPreferenceController extends Controller
{
    //
    public function index(
        Request $request,
        CommunicationPreferenceService $service
    ) {

        $customer = $request->user();

        $settings = $service->current($customer);

        $history = $customer
            ->communicationConsentEvents()
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate(10, ['*'], 'history_page');

        return response()
            ->view(
                'customer.account.communication.index',
                compact(
                    'customer',
                    'settings',
                    'history'
                )
            )
            ->header(
                'Cache-Control',
                'no-store, private'
            );
    }

    public function update(
        Request $request,
        CommunicationPreferenceService $service
    ) {

        $defaults = config('communication.defaults');

        $categories = array_keys($defaults);

        $rules = [

            'version' => [
                'required',
                'integer',
                'min:0',
            ],

            'consent_version' => [
                'required',
                'string',
                Rule::in([
                    config('communication.consent_version'),
                ]),
            ],

            'preferences' => [
                'required',
                'array:' . implode(',', $categories),
            ],

            'reminder_frequency' => [
                'required',
                Rule::in(
                    config(
                        'communication.reminders.frequencies'
                    )
                ),
            ],

            'reminder_time' => [
                'required',
                Rule::in(
                    config(
                        'communication.reminders.allowed_times'
                    )
                ),
            ],

            'user_id' => ['prohibited'],

            'source' => ['prohibited'],

            'ip_address' => ['prohibited'],

            'consent_text' => ['prohibited'],
        ];

        foreach ($defaults as $category => $channels) {

            $rules["preferences.$category"] = [

                'required',

                'array:' . implode(
                    ',',
                    array_keys($channels)
                ),
            ];

            foreach ($channels as $channel => $default) {

                $rules[
                    "preferences.$category.$channel"
                ] = [
                    'required',
                    'boolean',
                ];
            }
        }

        $validated = $request->validate($rules);

        $service->update(
            $request->user(),
            $validated,
            $request
        );

        return redirect()
            ->route('customer.communication.index')
            ->with(
                'success',
                'Your communication preferences '
                . 'have been saved successfully.'
            );
    }
    
}
