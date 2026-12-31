@extends('layouts.customer')

@section('title', 'Notifications')
@section('page_heading', 'Notifications')

@section('dashboard-content')
<div class="mx-auto max-w-4xl space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">Notifications</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $unreadCount }} unread · Savings, payments, payouts and account updates</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('customer.communication.index') }}" class="rounded-xl border bg-white px-4 py-2 text-sm font-semibold text-slate-700">Preferences</a>
            @if($unreadCount > 0)
                <form method="POST" action="{{ route('customer.notifications.read-all') }}">
                    @csrf
                    @method('PATCH')
                    <button type="submit" class="rounded-xl border bg-white px-4 py-2 text-sm font-semibold text-slate-700">Mark all as read</button>
                </form>
            @endif
        </div>
    </div>
    @if(session('success'))
        <div role="status" class="rounded-xl bg-emerald-50 p-4 text-sm text-emerald-800">{{ session('success') }}</div>
    @endif
    <nav aria-label="Notification filter" class="flex flex-wrap gap-2">
        @foreach(['all' => 'All', 'unread' => 'Unread', 'read' => 'Read'] as $value => $label)
            <a href="{{ route('customer.notifications.index', ['status' => $value]) }}"
               @if($filter === $value) aria-current="page" @endif
               class="rounded-lg px-4 py-2 text-sm font-semibold {{ $filter === $value ? 'bg-emerald-700 text-white' : 'border bg-white text-slate-700' }}">{{ $label }}</a>
        @endforeach
    </nav>
    <section class="divide-y overflow-hidden rounded-2xl border bg-white">
        @forelse($notifications as $notification)
            @php
                $data = $notification->data;
                $type = $data['type'] ?? '';
                $category = match($type) {
                    'payment' => 'Payment',
                    'payout' => 'Payout',
                    'savings', 'progress', 'reminder' => 'Savings',
                    'support' => 'Support',
                    'account', 'kyc' => 'Account',
                    default => 'Update',
                };
                // Only known internal route names. Never trust a stored arbitrary URL.
                $challengeId = $data['challenge_id'] ?? null;
                $payoutId = $data['payout_id'] ?? null;
                $link = match(true) {
                    $type === 'payout' && is_int($payoutId) && $payoutId > 0 => route('customer.payouts.show', $payoutId),
                    in_array($type, ['savings', 'payment', 'progress'], true) && is_int($challengeId) && $challengeId > 0 => route('customer.savings.show', $challengeId),
                    $type === 'reminder' => route('customer.savings.index'),
                    $type === 'account' => route('dashboard'),
                    $type === 'kyc' => route('customer.kyc.show'),
                    $type === 'support' => route('customer.support.index'),
                    default => null,
                };
            @endphp
            <article class="p-5 {{ $notification->read_at === null ? 'bg-emerald-50/40' : '' }}">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-xs font-semibold text-emerald-700">{{ $category }}</span>
                        @if($notification->read_at === null)
                            <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-700">New</span>
                        @endif
                    </div>
                    <time datetime="{{ $notification->created_at?->toIso8601String() }}" class="text-xs text-slate-500">{{ $notification->created_at?->timezone('Africa/Accra')->format('d M Y, H:i') }}</time>
                </div>
                <h2 class="mt-2 font-semibold text-slate-900">{{ $data['title'] ?? 'Notification' }}</h2>
                <p class="mt-1 break-words text-sm text-slate-600">{{ $data['message'] ?? '' }}</p>
                @if(!empty($data['reason']))
                    <p class="mt-2 break-words text-sm text-slate-600">Reason: {{ $data['reason'] }}</p>
                @endif
                <div class="mt-4 flex flex-wrap gap-4">
                    @if($link)
                        <a href="{{ $link }}" class="text-sm font-semibold text-emerald-700">View details</a>
                    @endif
                    @if($notification->read_at === null)
                        <form method="POST" action="{{ route('customer.notifications.read', $notification->id) }}">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="text-sm font-semibold text-slate-700">Mark as read</button>
                        </form>
                    @endif
                </div>
            </article>
        @empty
            <div class="p-12 text-center">
                <h2 class="font-semibold text-slate-900">No {{ $filter === 'all' ? '' : $filter . ' ' }}notifications</h2>
                <p class="mt-2 text-sm text-slate-500">New updates will appear in your inbox.</p>
            </div>
        @endforelse
    </section>
    {{ $notifications->links() }}
</div>
@endsection
