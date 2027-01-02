@extends('layouts.admin')
@section('title', 'SMS reminders')
@section('page_heading', 'SMS reminders')
@section('content')
<div class="space-y-5">
    <div class="rounded-xl border bg-white p-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold text-slate-900">Savings contribution reminders</h2>
                <p class="mt-1 text-sm text-slate-600">Send a personalized reminder to one customer, selected customers, or all eligible matching customers.</p>
            </div>
            <span class="rounded-full px-3 py-1 text-xs font-semibold {{ config('sms_reminders.dry_run') ? 'bg-amber-100 text-amber-900' : (config('sms_reminders.live_enabled') ? 'bg-emerald-100 text-emerald-900' : 'bg-red-100 text-red-900') }}">
                {{ config('sms_reminders.dry_run') ? 'Dry run — no SMS sent' : (config('sms_reminders.live_enabled') ? 'Live delivery' : 'Live delivery disabled') }}
            </span>
        </div>
        <form method="GET" action="{{ route('admin.savings-reminders.index') }}" class="mt-5 grid gap-3 sm:grid-cols-3">
            <div>
                <label for="reminder-mode" class="block text-sm font-medium text-slate-700">Reminder type</label>
                <select id="reminder-mode" name="mode" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                    <option value="due" @selected($mode === 'due')>Due / overdue contributions</option>
                    <option value="remaining" @selected($mode === 'remaining')>Remaining savings target</option>
                </select>
            </div>
            <div>
                <label for="reminder-search" class="block text-sm font-medium text-slate-700">Find customer</label>
                <input id="reminder-search" name="q" value="{{ $search }}" maxlength="100" placeholder="Name, phone or email" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
            </div>
            <div class="flex items-end gap-2">
                <button class="rounded-lg bg-slate-800 px-4 py-2 text-sm font-semibold text-white">Filter</button>
                <a class="rounded-lg border px-4 py-2 text-sm" href="{{ route('admin.savings-reminders.index') }}">Reset</a>
            </div>
        </form>
        <p class="mt-3 text-xs text-slate-500">{{ $mode === 'due' ? 'Unpaid scheduled contributions through today (GMT).' : 'Total remaining target, including future contributions; not all of this amount is due today.' }} Plans with pending payment verification are excluded.</p>
    </div>

    @if(session('success'))
        <p role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-900">{{ session('success') }}</p>
    @endif
    @if($errors->any())
        <div role="alert" class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
    @endif

    <section class="overflow-hidden rounded-xl border bg-white" x-data="{ selected: [], eligible: @js($assessments->filter(fn ($a) => !$a['reason'])->keys()->map(fn ($id) => (string) $id)->values()->all()) }">
        <form method="POST" id="reminder-preview" action="{{ route('admin.savings-reminders.preview') }}">
            @csrf
            <input type="hidden" name="mode" value="{{ $mode }}">
            <input type="hidden" name="q" value="{{ $search }}">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b p-4">
                <div>
                    <h3 class="font-semibold">Customers with outstanding savings</h3>
                    <p class="mt-1 text-xs text-slate-500">Up to {{ config('sms_reminders.batch_limit') }} eligible customers per batch. Preview before sending.</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="submit" name="scope" value="selected" class="rounded-lg border border-emerald-700 px-3 py-2 text-sm font-semibold text-emerald-800">Preview selected</button>
                    <button type="submit" name="scope" value="all" class="rounded-lg bg-emerald-700 px-3 py-2 text-sm font-semibold text-white">Preview all matching</button>
                </div>
            </div>
        </form>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs text-slate-600">
                    <tr>
                        <th class="p-3"><input type="checkbox" aria-label="Select all eligible on this page" :checked="eligible.length > 0 && selected.length === eligible.length" @change="selected = $event.target.checked ? [...eligible] : []" class="rounded border-slate-300"></th>
                        <th class="p-3">Customer</th><th class="p-3">Amount (GHS)</th><th class="p-3">SMS eligibility</th><th class="p-3">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    @forelse($customers as $customer)
                        @php($a = $assessments[$customer->id])
                        <tr>
                            <td class="p-3"><input form="reminder-preview" type="checkbox" name="customer_ids[]" value="{{ $customer->id }}" x-model="selected" @disabled($a['reason']) aria-label="Select {{ $customer->name }}" class="rounded border-slate-300"></td>
                            <td class="p-3"><p class="font-semibold text-slate-900">{{ $customer->name }}</p><p class="text-xs text-slate-500">{{ $a['phone'] ? '***'.substr($a['phone'], -4) : 'No valid number' }}</p></td>
                            <td class="whitespace-nowrap p-3 font-medium tabular-nums">{{ $a['amount'] }}</td>
                            <td class="p-3"><span class="{{ $a['reason'] ? 'text-amber-800' : 'text-emerald-700' }}">{{ $a['reason'] ?? 'Ready' }}</span></td>
                            <td class="p-3">
                                @if(!$a['reason'])
                                    <button form="reminder-preview" type="submit" name="single_customer_id" value="{{ $customer->id }}" class="rounded-lg border px-3 py-1.5 font-semibold text-emerald-800">Preview SMS</button>
                                @elseif($a['reason'] === 'Phone confirmation required')
                                    <details class="min-w-[220px]">
                                        <summary class="cursor-pointer font-semibold text-emerald-800">Confirm phone ownership</summary>
                                        <form method="POST" action="{{ route('admin.savings-reminders.confirm-phone', $customer) }}" class="mt-3 space-y-2 rounded-lg bg-slate-50 p-3">
                                            @csrf
                                            <p class="text-xs">Registered number: +{{ $a['phone'] }}. Confirm directly with the identified customer before proceeding.</p>
                                            <label class="block text-xs font-medium">Last four digits confirmed by customer<input maxlength="4" pattern="[0-9]{4}" inputmode="numeric" name="last_four" required class="mt-1 w-full rounded border-slate-300 text-sm"></label>
                                            <label class="flex items-start gap-2 text-xs"><input type="checkbox" name="attestation" value="1" required class="mt-0.5 rounded border-slate-300">I contacted the identified customer, verified this is their privately controlled number, and confirmed they agree to receive savings amounts by SMS.</label>
                                            <button class="rounded bg-emerald-700 px-3 py-1.5 text-xs font-semibold text-white">Record confirmation</button>
                                        </form>
                                    </details>
                                @else
                                    <span class="text-xs text-slate-500">Not eligible</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="p-8 text-center text-slate-500">No customers match the current filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t p-4">{{ $customers->links() }}</div>
    </section>
    <section class="overflow-hidden rounded-xl border bg-white">
        <h3 class="border-b p-4 font-semibold">Recent reminder batches</h3>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs text-slate-600"><tr><th class="p-3">Submitted</th><th class="p-3">Officer</th><th class="p-3">Type</th><th class="p-3">Mode</th><th class="p-3"></th></tr></thead>
                <tbody class="divide-y">
                    @forelse($history as $batch)
                        <tr><td class="p-3">{{ $batch->confirmed_at }}</td><td class="p-3">{{ $batch->actor }}</td><td class="p-3">{{ $batch->mode === 'due' ? 'Due' : 'Remaining' }}</td><td class="p-3">{{ $batch->dry_run ? 'Dry run' : 'Live' }}</td><td class="p-3"><a class="font-semibold text-emerald-800" href="{{ route('admin.savings-reminders.show', $batch->id) }}">View results</a></td></tr>
                    @empty
                        <tr><td colspan="5" class="p-6 text-center text-slate-500">No submitted reminder batches yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
