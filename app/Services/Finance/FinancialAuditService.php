<?php

namespace App\Services\Finance;

use App\Models\FinancialAuditEvent;
use App\Models\User;
use Illuminate\Support\Str;

class FinancialAuditService
{
    public function record(
        ?User $actor,
        string $action,
        string $subjectType,
        int $subjectId,
        array $metadata = []
    ): FinancialAuditEvent {

        $event = new FinancialAuditEvent();

        $event->forceFill([
            'event_reference' => (string) Str::uuid(),

            'actor_id' => $actor?->id,

            'action' => $action,

            'subject_type' => $subjectType,

            'subject_id' => $subjectId,

            'metadata' => $metadata,

            'request_reference' => app()->runningInConsole()
                ? null
                : request()->attributes->get('request_reference'),

            'occurred_at' => now(),

        ])->save();

        return $event;
    }
}
