<?php

namespace App\Services\Security;

use App\Models\AccountSecurityEvent;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AccountSecurityService
{
    public function record(
        User $user,
        string $event,
        ?Request $request = null
    ): AccountSecurityEvent {

        $record = new AccountSecurityEvent();

        $record->forceFill([
            'user_id' => $user->id,

            'event' => $event,

            'ip_address' => $request?->ip(),

            'user_agent' => $request
                ? Str::limit(
                    (string) $request->userAgent(),
                    1000,
                    ''
                )
                : null,

            'occurred_at' => now(),
        ]);

        $record->save();

        return $record;
    }

    public function recordSafely(
        User $user,
        string $event,
        ?Request $request = null
    ): void {

        try {

            $this->record(
                $user,
                $event,
                $request
            );

        } catch (\Throwable $exception) {

            report($exception);
        }
    }
}
