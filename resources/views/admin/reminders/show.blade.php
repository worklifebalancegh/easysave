@extends('layouts.admin')
@section('title', $record->confirmed_at ? 'SMS reminder results' : 'Preview SMS reminders')
@section('page_heading', $record->confirmed_at ? 'SMS reminder results' : 'Preview SMS reminders')
@section('content')
<div class="space-y-5">
    <a href="{{ route('admin.savings-reminders.index') }}" class="text-sm font-semibold text-emerald-800">← Back to SMS reminders</a>
    @if(session('success'))<p role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-900">{{ session('success') }}</p>@endif
    @if($errors->any())<div role="alert" class="rounded-lg bg-red-50 p-3 text-sm text-red-800">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    <section class="rounded-xl border bg-white p-5">
        <h2 class="text-xl font-semibold">{{ $record->mode === 'due' ? 'Due / overdue contributions' : 'Remaining savings target' }}</h2>
        <p class="mt-1 text-sm text-slate-600">{{ $rows->count() }} personalized SMS reminder(s) · {{ $record->dry_run ? 'Dry run — no SMS will be sent' : 'Live delivery — SMS credits may be charged' }}</p>
        @if($record->confirmed_at)
            <div class="mt-4 flex flex-wrap gap-2">
                @foreach($rows->countBy('status') as $status => $count)
                    <span class="rounded-lg bg-slate-100 px-3 py-2 text-sm font-medium">{{ ucfirst($status) }}: {{ $count }}</span>
                @endforeach
            </div>
            <p class="mt-4 text-sm text-slate-600">Accepted means Arkesel accepted the request, not that the handset received it. Check the Arkesel dashboard for delivery. A queued or sending row may still be processing; never resend an unknown or interrupted message until reconciled.</p>
            <a href="{{ route('admin.savings-reminders.show', $record->id) }}" class="mt-3 inline-block rounded-lg border px-4 py-2 text-sm font-semibold">Refresh results</a>
        @elseif($expired)
            <p class="mt-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">Preview expired. Return to the reminder center and generate a new preview.</p>
        @else
            <p class="mt-3 text-sm text-slate-600">Each SMS will be checked again against the latest outstanding amount, customer consent and confirmed phone. Changed records are skipped. The greeting uses Ghana time when the message is sent.</p>
            <form method="POST" action="{{ route('admin.savings-reminders.send', $record->id) }}" class="mt-4 space-y-3">
                @csrf
                <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="confirm" value="1" required class="mt-1 rounded border-slate-300">I reviewed these recipients and messages and authorize this {{ $record->dry_run ? 'simulation' : 'live send' }}.</label>
                <button type="submit" class="rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white">{{ $record->dry_run ? 'Run simulation' : 'Send '.$rows->count().' SMS reminders' }}</button>
            </form>
        @endif
    </section>
    <section class="overflow-hidden rounded-xl border bg-white">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs text-slate-600"><tr><th class="p-3">Recipient</th><th class="p-3">{{ $record->confirmed_at ? 'Reminder amount (GHS)' : 'Message preview' }}</th><th class="p-3">Status</th></tr></thead>
                <tbody class="divide-y">
                    @foreach($rows as $row)
                        <tr>
                            <td class="p-3 align-top"><p class="font-semibold">{{ $row->name }}</p><p class="text-xs text-slate-500">***{{ $row->phone_last_four }}</p></td>
                            <td class="max-w-md p-3 align-top text-slate-700">@if($record->confirmed_at)
                                    {{ $row->amount }}
                                @else
                                    {{ \App\Services\Communication\ManualSavingsReminderService::message($record->mode, (string) $row->amount, $row->name) }}
                                @endif</td>
                            <td class="p-3 align-top"><p class="font-semibold">{{ ucfirst($row->status) }}</p>@if($row->detail)<p class="mt-1 text-xs text-slate-500">{{ $row->detail }}</p>@endif @if($row->provider_ref)<p class="mt-1 break-all text-xs text-slate-500">Ref: {{ $row->provider_ref }}</p>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
