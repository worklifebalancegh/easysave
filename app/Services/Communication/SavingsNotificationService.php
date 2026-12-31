<?php

namespace App\Services\Communication;

use App\Models\CommunicationConsentEvent;
use App\Models\CommunicationPreference;
use App\Models\User;
use App\Notifications\SavingsActivityNotification;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class SavingsNotificationService
{
    private array $counts = [];
    private bool $dryRun;
    private CarbonImmutable $now;
    private CarbonImmutable $from;

    public function dispatch(CarbonImmutable $now, CarbonImmutable $start, bool $dryRun, ?int $customerId = null): array
    {
        $this->now = $now->setTimezone('Africa/Accra');
        $this->from = $start->greaterThan($this->now->subDays((int) config('customer_notifications.lookback_days', 7)))
            ? $start : $this->now->subDays((int) config('customer_notifications.lookback_days', 7));
        $this->dryRun = $dryRun;
        $this->counts = ['created' => 0, 'existing' => 0, 'would_create' => 0];

        if ($this->from->greaterThan($this->now)) {
            return $this->counts;
        }

        $eligible = User::role('customer')->where('users.is_active', true)
            ->whereNotNull('users.email_verified_at')
            ->when($customerId !== null, fn ($q) => $q->where('users.id', $customerId))
            ->select('users.id');

        $this->transactionUpdates(clone $eligible);
        $this->maturityUpdates(clone $eligible);
        $this->optionalUpdates(clone $eligible);

        return $this->counts;
    }

    private function transactionUpdates($eligible): void
    {
        // Only persisted decisions; no financial operation is invoked.
        DB::table('payments as p')->join('savings_challenges as c', 'c.id', '=', 'p.savings_challenge_id')
            ->whereColumn('p.user_id', 'c.user_id')->whereIn('p.user_id', clone $eligible)
            ->where('p.currency', 'GHS')->whereIn('p.status', ['approved', 'rejected'])
            ->whereBetween('p.verified_at', [$this->from, $this->now])
            ->select('p.id as source_id', 'p.user_id', 'p.status', 'c.id as challenge_id')
            ->chunkById(200, function ($rows) {
                foreach ($rows as $row) {
                    $approved = $row->status === 'approved';
                    $this->publish((int) $row->user_id, "payment:{$row->source_id}:{$row->status}", [
                        'type' => 'payment', 'title' => $approved ? 'Payment approved' : 'Payment not approved',
                        'message' => $approved
                            ? 'Your submitted contribution has been approved. Check your challenge and receipt.'
                            : 'Your submitted payment was not approved. Review your payment history or contact support.',
                        'challenge_id' => (int) $row->challenge_id,
                    ]);
                }
            }, 'p.id', 'source_id');

        foreach ([
            ['enrollment_approved_at', 'enrollment-approved', 'Savings enrollment approved', 'Your enrollment was approved. Open your challenge to see its current status.'],
            ['activated_at', 'activated', 'Savings challenge activated', 'Your challenge was activated. View your contribution schedule.'],
            ['completed_at', 'completed', 'Savings challenge completed', 'Your challenge was marked complete. Payout eligibility is assessed separately.'],
            ['activation_reviewed_at', 'enrollment-rejected', 'Enrollment not approved', 'Your savings enrollment was not approved. Open your challenge for details.'],
        ] as [$column, $key, $title, $message]) {
            DB::table('savings_challenges as c')->whereIn('c.user_id', clone $eligible)
                ->whereBetween("c.$column", [$this->from, $this->now])
                ->when($key === 'enrollment-rejected', fn ($q) => $q->where('c.status', 'rejected'))
                ->when($key === 'completed', fn ($q) => $q->where('c.status', 'completed'))
                ->select('c.id as source_id', 'c.user_id')
                ->chunkById(200, function ($rows) use ($key, $title, $message) {
                    foreach ($rows as $row) {
                        $this->publish((int) $row->user_id, "challenge:{$row->source_id}:$key", [
                            'type' => 'savings', 'title' => $title, 'message' => $message,
                            'challenge_id' => (int) $row->source_id,
                        ]);
                    }
                }, 'c.id', 'source_id');
        }

        $messages = [
            'payout.requested' => ['Payout request received', 'Your payout request was recorded.'],
            'payout.review_started' => ['Payout review started', 'Your payout request entered administrative review.'],
            'payout.funds_reserved' => ['Payout funds reserved', 'Funds were reserved for your payout. This is not a completed transfer.'],
            'payout.exception_flagged' => ['Payout requires review', 'Your payout requires further verification.'],
            'payout.authorization_held' => ['Payout requires review', 'Your payout requires further verification.'],
            'payout.disbursement_held' => ['Payout on hold', 'The transfer outcome requires verification. Do not request a duplicate payout.'],
            'payout.test_settled' => ['Test payout settled', 'A test settlement was recorded. No real money transfer is confirmed by this update.'],
            'payout.reservation_reversed' => ['Payout reservation reversed', 'The reservation was reversed. Review your current savings balance and payout status.'],
            'payout.rejected' => ['Payout not approved', 'Your payout request was declined.'],
            'payout.cancelled' => ['Payout cancelled', 'Your payout request was cancelled.'],
        ];
        DB::table('savings_payout_events as e')
            ->join('savings_payout_requests as p', 'p.id', '=', 'e.savings_payout_request_id')
            ->join('savings_challenges as c', 'c.id', '=', 'p.savings_challenge_id')
            ->whereColumn('p.user_id', 'c.user_id')->whereIn('p.user_id', clone $eligible)
            ->where('p.currency', 'GHS')->whereIn('e.event', array_keys($messages))
            ->whereBetween('e.occurred_at', [$this->from, $this->now])
            ->select('e.id as source_id', 'p.user_id', 'p.id as payout_id', 'e.event')
            ->chunkById(200, function ($rows) use ($messages) {
                foreach ($rows as $row) {
                    [$title, $message] = $messages[$row->event];
                    $this->publish((int) $row->user_id, "payout-event:{$row->source_id}", [
                        'type' => 'payout', 'title' => $title,
                        'message' => $message . ' Open the request for its latest status.',
                        'payout_id' => (int) $row->payout_id,
                    ]);
                }
            }, 'e.id', 'source_id');
    }

    private function maturityUpdates($eligible): void
    {
        // The notification is a contractual-date update, not a payout assessment.
        DB::table('savings_challenge_maturities as m')
            ->join('savings_challenges as c', 'c.id', '=', 'm.savings_challenge_id')
            ->join('savings_challenge_acceptances as a', 'a.id', '=', 'm.savings_challenge_acceptance_id')
            ->whereColumn('a.savings_challenge_id', 'c.id')->whereColumn('a.user_id', 'c.user_id')
            ->whereColumn('a.agreement_hash', 'm.agreement_hash')
            ->whereColumn('m.recorded_by', '!=', 'm.confirmed_by')
            ->whereColumn('m.maturity_date', '>=', 'c.end_date')
            ->whereIn('c.user_id', clone $eligible)->whereIn('c.status', ['active', 'completed'])
            ->whereNotNull('m.confirmed_at')->where('m.confirmed_at', '<=', $this->now)
            ->where('m.maturity_date', '<', $this->now->toDateString())
            ->where(function ($q) {
                $q->where('m.maturity_date', '>=', $this->from->subDay()->toDateString())
                    ->orWhere('m.confirmed_at', '>=', $this->from);
            })
            ->select('m.id as source_id', 'c.id as challenge_id', 'c.user_id', 'm.maturity_date', 'm.confirmed_at')
            ->chunkById(200, function ($rows) {
                foreach ($rows as $row) {
                    $boundary = CarbonImmutable::parse($row->maturity_date, 'Africa/Accra')->addDay()->startOfDay();
                    $confirmed = CarbonImmutable::parse($row->confirmed_at, 'Africa/Accra');
                    $eventAt = $boundary->greaterThan($confirmed) ? $boundary : $confirmed;
                    if ($eventAt->lessThan($this->from) || $eventAt->greaterThan($this->now)) {
                        continue;
                    }
                    $this->publish((int) $row->user_id, "maturity:{$row->source_id}", [
                        'type' => 'savings', 'title' => 'Contractual maturity day ended',
                        'message' => 'The recorded maturity day has ended. Completion and payout eligibility checks still apply.',
                        'challenge_id' => (int) $row->challenge_id,
                    ]);
                }
            }, 'm.id', 'source_id');
    }

    private function optionalUpdates($eligible): void
    {
        CommunicationPreference::query()->whereIn('user_id', $eligible)->chunkById(100, function ($rows) {
            foreach ($rows as $candidate) {
                // Preference updates lock the User first; re-check saved consent under the same lock.
                // A dry run uses only reads; never inserts or changes notification read status.
                if ($this->dryRun) {
                    $this->optionalForUser((int) $candidate->user_id, false);
                } else {
                    DB::transaction(fn () => $this->optionalForUser((int) $candidate->user_id, true));
                }
            }
        });
    }

    private function optionalForUser(int $id, bool $lock): void
    {
        $query = User::query()->whereKey($id);
        $user = ($lock ? $query->lockForUpdate() : $query)->first();
        if (!$user || !$user->hasRole('customer') || !$user->is_active || !$user->hasVerifiedEmail()) {
            return;
        }
        $query = CommunicationPreference::query()->where('user_id', $id);
        $preference = ($lock ? $query->lockForUpdate() : $query)->first();
        if (!$preference) {
            return;
        }
        $consent = CommunicationConsentEvent::query()->where('user_id', $id)
            ->where('preference_version', $preference->version)->first();
        if (!$consent
            || $consent->consent_version !== config('communication.consent_version')
            || $consent->consent_text !== config('communication.consent_text')
            || !$consent->occurred_at || $consent->occurred_at->gt($this->now)) {
            return;
        }

        if ($this->allows($preference, $consent, 'savings_progress')) {
            DB::table('savings_challenges')->where('user_id', $id)
                ->whereIn('status', ['active', 'completed'])
                ->where('target_amount', '>', 0)->whereColumn('total_contributed', 'target_amount')
                ->whereBetween('fully_funded_at', [$this->from, $this->now])
                ->where('fully_funded_at', '>=', $consent->occurred_at)
                ->select('id')->chunkById(100, function ($rows) use ($id) {
                    foreach ($rows as $row) {
                        $this->publish($id, "challenge:{$row->id}:target", [
                            'type' => 'progress', 'title' => 'Savings target recorded as reached',
                            'message' => 'Your recorded savings target has been reached. Completion and payout checks remain separate.',
                            'challenge_id' => (int) $row->id,
                        ]);
                    }
                });
        }

        $frequency = $preference->reminder_frequency;
        $time = $preference->reminder_time;
        if (!$this->allows($preference, $consent, 'savings_reminders')
            || data_get($consent->new_settings, 'reminder_frequency') !== $frequency
            || data_get($consent->new_settings, 'reminder_time') !== $time
            || $user->account_status !== 'approved' || $user->must_change_password
            || $user->customerProfile?->kyc_status !== 'verified'
            || !in_array($time, config('communication.reminders.allowed_times', []), true)
            || $this->now->format('H:i') < $time) {
            return;
        }

        $days = match ($frequency) {
            'due' => 1,
            'weekly' => $this->now->isMonday() ? 7 : null,
            'monthly' => $this->now->day === 1 ? $this->now->daysInMonth - 1 : null,
            default => null,
        };
        if ($days === null) {
            return;
        }
        $today = $this->now->toDateString();
        $through = $this->now->addDays($days)->toDateString();

        $row = DB::table('savings_schedules as s')
            ->join('savings_challenges as c', 'c.id', '=', 's.savings_challenge_id')
            ->where('c.user_id', $id)->whereIn('c.status', ['active', 'pending_payment'])
            ->where('c.target_amount', '>', 0)->whereColumn('c.total_contributed', '<', 'c.target_amount')
            ->where('s.expected_amount', '>', 0)->where('s.paid_amount', '>=', 0)
            ->whereColumn('s.paid_amount', '<', 's.expected_amount')
            ->where('s.due_date', '<=', $through)
            ->whereNotExists(function ($q) use ($id) {
                $q->selectRaw('1')->from('payments as p')
                    ->whereColumn('p.savings_challenge_id', 'c.id')
                    ->where('p.user_id', $id)->where('p.currency', 'GHS')->where('p.status', 'pending');
            })
            ->selectRaw('COUNT(*) AS total, COUNT(DISTINCT c.id) AS challenges, SUM(CASE WHEN s.due_date < ? THEN 1 ELSE 0 END) AS overdue', [$today])
            ->first();

        if ((int) $row->total > 0) {
            $this->publish($id, "reminder:$today", [
                'type' => 'reminder', 'title' => 'Savings contribution reminder',
                'message' => sprintf(
                    '%d recorded outstanding instalment(s) across %d challenge(s) through %s, including %d overdue. Check your current schedule before paying.',
                    $row->total, $row->challenges, $through, $row->overdue
                ),
            ]);
        }
    }

    private function allows(CommunicationPreference $preference, CommunicationConsentEvent $consent, string $category): bool
    {
        return (bool) config('communication.channels.database.enabled')
            && $preference->allows($category, 'database')
            && data_get($consent->new_settings, "preferences.$category.database") === true;
    }

    private function publish(int $userId, string $key, array $payload): void
    {
        $id = (string) Uuid::uuid5(Uuid::NAMESPACE_URL, "easysavegh:customer-notification:v1:$userId:$key");
        if ($this->dryRun) {
            $this->counts[DatabaseNotification::query()->whereKey($id)->exists() ? 'existing' : 'would_create']++;
            return;
        }

        // The existing notifications primary key enforces idempotency even on overlapping runs.
        // Do not use updateOrCreate: repeated scans must not overwrite read_at or existing messages.
        $notification = DatabaseNotification::query()->createOrFirst(['id' => $id], [
            'type' => SavingsActivityNotification::class,
            'notifiable_type' => (new User)->getMorphClass(),
            'notifiable_id' => $userId,
            'data' => $payload,
            'read_at' => null,
        ]);
        $this->counts[$notification->wasRecentlyCreated ? 'created' : 'existing']++;
    }
}
