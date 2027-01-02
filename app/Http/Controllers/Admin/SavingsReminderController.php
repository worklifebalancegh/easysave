<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SendManualSavingsReminder;
use App\Models\User;
use App\Services\Communication\ManualSavingsReminderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class SavingsReminderController extends Controller
{
    public function index(Request $request, ManualSavingsReminderService $service)
    {
        [$mode, $search] = $this->filters($request);
        $customers = $service->candidates($mode, $search)->orderBy('id')->paginate(25)->withQueryString();
        $assessments = $customers->getCollection()->mapWithKeys(fn ($user) => [$user->id => $service->assessment($user, $mode)]);
        $history = DB::table('sms_reminder_batches as b')->join('users as u', 'u.id', '=', 'b.created_by')
            ->whereNotNull('b.confirmed_at')->latest('b.confirmed_at')->limit(15)
            ->select('b.*', 'u.name as actor')->get();
        return response()->view('admin.reminders.index', compact('customers', 'assessments', 'mode', 'search', 'history'))
            ->header('Cache-Control', 'no-store, private');
    }

    public function confirmPhone(Request $request, User $customer, ManualSavingsReminderService $service)
    {
        $validated = $request->validate(['last_four' => ['required', 'digits:4'], 'attestation' => ['accepted']]);
        DB::transaction(function () use ($request, $customer, $service, $validated) {
            $customer = User::query()->lockForUpdate()->findOrFail($customer->id);
            abort_unless($customer->hasRole('customer') && $customer->is_active
                && $customer->account_status === 'approved' && $customer->customerProfile?->kyc_status === 'verified', 403);
            $phone = $service->phone($customer->phone);
            $version = $service->consent($customer);
            if (!$phone || $version === null || substr($phone, -4) !== $validated['last_four']) {
                throw ValidationException::withMessages(['last_four' => 'Registered number or customer SMS consent has changed or is missing.']);
            }
            DB::table('sms_reminder_contacts')->insert([
                'user_id' => $customer->id, 'confirmed_by' => $request->user()->id,
                'phone_hash' => $service->hashPhone($phone), 'preference_version' => $version, 'confirmed_at' => now(),
            ]);
        });
        return back()->with('success', 'Phone ownership confirmation recorded.');
    }

    public function preview(Request $request, ManualSavingsReminderService $service)
    {
        [$mode, $search] = $this->filters($request);
        $limit = (int) config('sms_reminders.batch_limit', 100);
        $v = $request->validate([
            'scope' => ['nullable', Rule::in(['selected', 'all'])],
            'single_customer_id' => ['nullable', 'integer', 'min:1'],
            'customer_ids' => ['nullable', 'array', 'max:'.$limit],
            'customer_ids.*' => ['integer', 'min:1', 'distinct'],
        ]);
        $query = $service->candidates($mode, $search)->orderBy('id');
        if (!empty($v['single_customer_id'])) {
            $query->whereKey($v['single_customer_id']);
        } elseif (($v['scope'] ?? 'selected') !== 'all') {
            $query->whereIn('id', $v['customer_ids'] ?? []);
        }
        $eligible = [];
        $excluded = 0;
        foreach ($query->lazyById(100) as $customer) {
            $a = $service->assessment($customer, $mode);
            if ($a['reason']) { $excluded++; continue; }
            $eligible[] = ['user_id' => $customer->id, 'contact_id' => $a['contact_id'],
                'phone_hash' => $service->hashPhone($a['phone']), 'phone_last_four' => substr($a['phone'], -4),
                'amount' => $a['amount'], 'status' => 'draft', 'created_at' => now(), 'updated_at' => now()];
            if (count($eligible) > $limit) {
                throw ValidationException::withMessages(['scope' => "More than $limit eligible recipients. Narrow the search or select individual rows."]);
            }
        }
        if (!$eligible) throw ValidationException::withMessages(['scope' => 'No eligible recipients in this selection.']);
        $id = (string) Str::uuid();
        DB::transaction(function () use ($id, $request, $mode, $eligible) {
            DB::table('sms_reminder_batches')->insert(['id' => $id, 'created_by' => $request->user()->id,
                'mode' => $mode, 'dry_run' => (bool) config('sms_reminders.dry_run'),
                'created_at' => now(), 'updated_at' => now()]);
            DB::table('sms_reminder_recipients')->insert(array_map(fn ($r) => ['batch_id' => $id] + $r, $eligible));
        });
        return redirect()->route('admin.savings-reminders.show', $id)->with('success', count($eligible).' eligible recipient(s); '.$excluded.' excluded during preview.');
    }

    public function show(Request $request, string $batch)
    {
        $record = DB::table('sms_reminder_batches')->where('id', $batch)->first();
        abort_unless($record && ($record->confirmed_at || (int) $record->created_by === (int) $request->user()->id), 404);
        $rows = DB::table('sms_reminder_recipients as r')->join('users as u', 'u.id', '=', 'r.user_id')
            ->where('r.batch_id', $batch)->select('r.*', 'u.name')->orderBy('r.id')->get();
        $expired = now()->gt(\Illuminate\Support\Carbon::parse($record->created_at)->addMinutes(config('sms_reminders.preview_minutes', 15)));
        return response()->view('admin.reminders.show', compact('record', 'rows', 'expired'))->header('Cache-Control', 'no-store, private');
    }

    public function send(Request $request, string $batch)
    {
        $request->validate(['confirm' => ['accepted']]);
        $ids = DB::transaction(function () use ($request, $batch) {
            $record = DB::table('sms_reminder_batches')->where('id', $batch)->lockForUpdate()->first();
            abort_unless($record && (int) $record->created_by === (int) $request->user()->id, 404);
            if ($record->confirmed_at) return []; // A second click cannot send this batch again.
            if (now()->gt(\Illuminate\Support\Carbon::parse($record->created_at)->addMinutes(config('sms_reminders.preview_minutes', 15)))
                || (bool) $record->dry_run !== (bool) config('sms_reminders.dry_run')) {
                throw ValidationException::withMessages(['confirm' => 'Preview expired or delivery mode changed. Create a fresh preview.']);
            }
            if (!$record->dry_run && !config('sms_reminders.live_enabled')) {
                throw ValidationException::withMessages(['confirm' => 'Live sending is disabled.']);
            }
            if (!$record->dry_run && config('queue.default') !== 'database') {
                throw ValidationException::withMessages(['confirm' => 'Live sending requires QUEUE_CONNECTION=database.']);
            }
            DB::table('sms_reminder_batches')->where('id', $batch)->update(['confirmed_at' => now(), 'updated_at' => now()]);
            DB::table('sms_reminder_recipients')->where('batch_id', $batch)->where('status', 'draft')
                ->update(['status' => 'queued', 'updated_at' => now()]);
            return DB::table('sms_reminder_recipients')->where('batch_id', $batch)->where('status', 'queued')->pluck('id')->all();
        });
        foreach ($ids as $id) {
            try {
                Bus::dispatch((new SendManualSavingsReminder((int) $id))->onQueue('sms-reminders'));
            } catch (Throwable) {
                DB::table('sms_reminder_recipients')->where('id', $id)->where('status', 'queued')
                    ->update(['status' => 'failed', 'detail' => 'Queue dispatch failed; check queue before new preview.', 'updated_at' => now()]);
            }
        }
        return redirect()->route('admin.savings-reminders.show', $batch)->with('success', $ids ? 'Reminder batch submitted to the queue.' : 'This batch has already been submitted.');
    }

    private function filters(Request $request): array
    {
        $v = $request->validate(['mode' => ['nullable', Rule::in(['due', 'remaining'])], 'q' => ['nullable', 'string', 'max:100']]);
        return [$v['mode'] ?? 'due', trim($v['q'] ?? '')];
    }
}
