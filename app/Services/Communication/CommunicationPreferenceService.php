<?php

namespace App\Services\Communication;

use App\Models\User;
use App\Models\CommunicationPreference;
use App\Models\CommunicationConsentEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CommunicationPreferenceService
{
    public function current(User $user): array
    {
        $record = $user->communicationPreference()
            ->first();

        return [
            'preferences' => $record
                ? array_replace_recursive(
                    config('communication.defaults'),
                    $record->preferences
                )
                : config('communication.defaults'),

            'reminder_frequency' =>
                $record?->reminder_frequency
                ?? config(
                    'communication.reminders.default_frequency'
                ),

            'reminder_time' =>
                $record?->reminder_time
                ?? config(
                    'communication.reminders.default_time'
                ),

            'version' => $record?->version ?? 0,

            'saved' => $record !== null,
        ];
    }

    public function update(
        User $user,
        array $input,
        Request $request
    ): CommunicationPreference {

        return DB::transaction(function () use (
            $user,
            $input,
            $request
        ) {

            $lockedUser = User::query()
                ->lockForUpdate()
                ->findOrFail($user->id);

            $record = CommunicationPreference::query()
                ->where('user_id', $lockedUser->id)
                ->lockForUpdate()
                ->first();

            $currentVersion = $record?->version ?? 0;

            if (
                (int) $input['version']
                    !== $currentVersion
            ) {
                throw ValidationException::withMessages([
                    'version' =>
                        'Your preferences have changed. '
                        . 'Refresh this page and try again.',
                ]);
            }

            if (
                $input['consent_version']
                    !== config('communication.consent_version')
            ) {
                throw ValidationException::withMessages([
                    'consent_version' =>
                        'The communication consent wording '
                        . 'has changed. Refresh this page.',
                ]);
            }

            $preferences = [];

            foreach (
                config('communication.defaults')
                as $category => $channels
            ) {

                foreach ($channels as $channel => $default) {

                    $preferences[$category][$channel] =
                        in_array(
                            data_get(
                                $input,
                                "preferences.$category.$channel",
                                false
                            ),
                            [true, 1, '1'],
                            true
                        );
                }
            }

            $previousSettings = $record ? [

                'preferences' =>
                    $record->preferences,

                'reminder_frequency' =>
                    $record->reminder_frequency,

                'reminder_time' =>
                    $record->reminder_time,

            ] : null;

            $newSettings = [

                'preferences' => $preferences,

                'reminder_frequency' =>
                    $input['reminder_frequency'],

                'reminder_time' =>
                    $input['reminder_time'],
            ];

            $latestConsent = $record
                ? CommunicationConsentEvent::query()
                    ->where('user_id', $lockedUser->id)
                    ->where(
                        'preference_version',
                        $currentVersion
                    )
                    ->first()
                : null;

            if (
                $record

                && $previousSettings === $newSettings

                && $latestConsent?->consent_version
                    === config('communication.consent_version')

                && $latestConsent?->consent_text
                    === config('communication.consent_text')
            ) {
                return $record;
            }

            $record ??= new CommunicationPreference();

            $record->forceFill([

                'user_id' => $lockedUser->id,

                ...$newSettings,

                'version' => $currentVersion + 1,

            ])->save();

            $event = new CommunicationConsentEvent();

            $event->forceFill([

                'user_id' => $lockedUser->id,

                'preference_version' =>
                    $record->version,

                'previous_settings' =>
                    $previousSettings,

                'new_settings' =>
                    $newSettings,

                'consent_version' =>
                    config('communication.consent_version'),

                'consent_text' =>
                    config('communication.consent_text'),

                'source' => 'customer_portal',

                'ip_address' => $request->ip(),

                'user_agent' => Str::limit(
                    (string) $request->userAgent(),
                    1000,
                    ''
                ),

                'occurred_at' => now(),

            ])->save();

            return $record;

        }, 3);
    }
}
