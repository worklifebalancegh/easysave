<?php

namespace App\Services\Communication;

use App\Enums\CommunicationCategory;
use App\Models\User;

class CommunicationPolicy
{
    public function allows(
        User $user,
        CommunicationCategory $category,
        string $channel
    ): bool {

        if (!in_array(
            $channel,
            ['database', 'mail', 'sms', 'whatsapp'],
            true
        )) {
            return false;
        }

        if (!config(
            "communication.channels.$channel.enabled",
            false
        )) {
            return false;
        }

        /*
         * Essential communications.
         *
         * External SMS and WhatsApp delivery require
         * additional channel-specific authorization.
         */

        if ($category->isEssential()) {

            return match ($channel) {

                'database' => true,

                'mail' => filled($user->email)
                    && (
                        $user->hasVerifiedEmail()

                        || $category ===
                            CommunicationCategory::AccountVerification
                    ),

                default => false,
            };
        }

        /*
         * Optional communications.
         */

        if (!$user->is_active) {
            return false;
        }

        $supportedChannels = config(
            'communication.defaults.'
            . $category->value,
            []
        );

        if (!array_key_exists(
            $channel,
            $supportedChannels
        )) {
            return false;
        }

        $preference = $user
            ->communicationPreference()
            ->first();

        /*
         * Existing customers without saved preferences
         * may receive default optional in-app messages.
         *
         * External optional messages require a
         * saved preference record.
         */

        if (!$preference) {

            return $channel === 'database'

                && data_get(
                    config('communication.defaults'),
                    $category->value . '.' . $channel,
                    false
                ) === true;
        }

        if (!$preference->allows(
            $category->value,
            $channel
        )) {
            return false;
        }

        return match ($channel) {

            'database' => true,

            'mail' => filled($user->email)
                && $user->hasVerifiedEmail(),

            /*
             * Remain disabled until verified phone
             * ownership and provider consent checks
             * are implemented.
             */

            'sms', 'whatsapp' => false,

            default => false,
        };
    }

    public function channelsFor(
        User $user,
        CommunicationCategory $category
    ): array {

        return array_values(
            array_filter(
                ['database', 'mail', 'sms', 'whatsapp'],

                fn (string $channel) =>
                    $this->allows(
                        $user,
                        $category,
                        $channel
                    )
            )
        );
    }
}
