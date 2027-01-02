<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\Communication\ManualSavingsReminderService;
use App\Services\Communication\ArkeselSmsGateway;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;
use Throwable;

class SendManualSavingsReminder implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 1;
    public int $timeout = 25;
    public bool $failOnTimeout = true;

    public function __construct(public int $recipientId) {}

    public function handle(ManualSavingsReminderService $service): void
    {
        // Claim once before any network call. Ambiguous sends are never automatically retried.
        $claimed = DB::transaction(function () {
            $row = DB::table('sms_reminder_recipients')->find($this->recipientId);
            if (!$row || $row->status !== 'queued') return false;
            DB::table('users')->where('id', $row->user_id)->lockForUpdate()->first();
            $row = DB::table('sms_reminder_recipients')->where('id', $this->recipientId)->lockForUpdate()->first();
            if (!$row || $row->status !== 'queued') return false;
            $batch = DB::table('sms_reminder_batches')->find($row->batch_id);
            if (!$batch->dry_run && DB::table('sms_reminder_recipients as r')
                ->join('sms_reminder_batches as b', 'b.id', '=', 'r.batch_id')
                ->where('r.user_id', $row->user_id)->where('r.phone_hash', $row->phone_hash)
                ->where('b.dry_run', false)->where('b.mode', $batch->mode)->where('r.amount', $row->amount)
                ->whereIn('r.status', ['sending', 'accepted', 'unknown'])
                ->where('r.attempted_at', '>=', now()->subMinutes(5))->exists()) {
                DB::table('sms_reminder_recipients')->where('id', $this->recipientId)
                    ->update(['status' => 'skipped', 'detail' => 'Identical live reminder attempted within five minutes.', 'updated_at' => now()]);
                return false;
            }
            return DB::table('sms_reminder_recipients')->where('id', $this->recipientId)
                ->where('status', 'queued')->update(['status' => 'sending', 'attempted_at' => now(), 'updated_at' => now()]) === 1;
        }, 3);
        if (!$claimed) return;

        try {
            $row = DB::table('sms_reminder_recipients')->find($this->recipientId);
            $batch = DB::table('sms_reminder_batches')->find($row->batch_id);
            $actor = User::find($batch->created_by);
            $user = User::find($row->user_id);
            if (!$actor || !$actor->is_active || !$actor->hasVerifiedEmail()
                || $actor->must_change_password || !$actor->can('savings-reminders.send')
                || !(\App\Support\StaffAccess::isOwner($actor) || \App\Support\StaffAccess::isOperator($actor))
                || !$user || !$batch->confirmed_at || now()->gt(\Illuminate\Support\Carbon::parse($batch->confirmed_at)->addMinutes(config('sms_reminders.queue_minutes', 30)))) {
                $this->finish('skipped', 'Expired batch or account access changed.'); return;
            }
            $current = $service->assessment($user, $batch->mode);
            if ($current['reason'] || (int) $current['contact_id'] !== (int) $row->contact_id
                || !hash_equals($row->phone_hash, $service->hashPhone($current['phone']))
                || bccomp($current['amount'], (string) $row->amount, 2) !== 0) {
                $this->finish('skipped', 'Eligibility, phone, consent or amount changed. Create a fresh preview.'); return;
            }
            if ((bool) $batch->dry_run !== (bool) config('sms_reminders.dry_run')) {
                $this->finish('skipped', 'Delivery mode changed after preview.'); return;
            }
            if ($batch->dry_run) {
                $this->finish('simulated', 'Dry run; no network request or SMS.'); return;
            }
            $result = app(ArkeselSmsGateway::class)->send(
                $current['phone'], $service->message($batch->mode, $current['amount'], $user->name)
            );
            $this->finish($result['status'], $result['detail'], $result['ref']);
        } catch (Throwable) {
            // Do not log provider payloads, keys, phone numbers or message bodies.
            $this->finish('unknown', 'Processing interrupted; reconcile in Arkesel before resending.');
        }
    }

    public function failed(?Throwable $exception): void
    {
        DB::table('sms_reminder_recipients')->where('id', $this->recipientId)
            ->whereIn('status', ['queued', 'sending'])
            ->update(['status' => 'unknown', 'detail' => 'Queue interrupted; check Arkesel before resending.', 'updated_at' => now()]);
    }

    private function finish(string $status, string $detail, ?string $ref = null): void
    {
        DB::table('sms_reminder_recipients')->where('id', $this->recipientId)->where('status', 'sending')
            ->update(['status' => $status, 'detail' => $detail, 'provider_ref' => $ref, 'updated_at' => now()]);
    }
}
