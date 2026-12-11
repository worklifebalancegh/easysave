
@extends('layouts.customer')

@section('title', 'Notifications')
@section('page_heading', 'Notifications')

@section('dashboard-content')

<div class="mx-auto max-w-4xl space-y-6">

    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h2 class="text-2xl font-bold text-gray-900">
                Notifications
            </h2>

            <p class="mt-1 text-sm text-gray-500">
                Account updates, verification decisions and important alerts.
            </p>
        </div>


<a href="{{ route('customer.communication.index') }}"
   class="inline-flex items-center rounded-xl
          border bg-white px-4 py-2
          text-sm font-semibold text-slate-700">

    Notification Preferences

</a>


        <form method="POST"
              action="{{ route('customer.notifications.read-all') }}">
            @csrf
            @method('PATCH')

            <button
                type="submit"
                class="rounded-xl border border-gray-200 bg-white px-4 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50"
            >
                Mark All as Read
            </button>
        </form>
    </div>

    <div class="overflow-hidden rounded-2xl border border-gray-200 bg-white">

        @forelse($notifications as $notification)

            <div class="border-b border-gray-100 p-5
                {{ is_null($notification->read_at) ? 'bg-emerald-50/40' : '' }}">

                <div class="flex items-start gap-4">

                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-emerald-100 text-emerald-700">
                        🔔
                    </div>

                    <div class="min-w-0 flex-1">

                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="font-semibold text-gray-900">
                                {{ $notification->data['title'] ?? 'Notification' }}
                            </h3>

                            @if(is_null($notification->read_at))
                                <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-700">
                                    New
                                </span>
                            @endif
                        </div>

                        <p class="mt-2 text-sm text-gray-600">
                            {{ $notification->data['message'] ?? '' }}
                        </p>

                        @if(!empty($notification->data['reason']))
                            <p class="mt-2 text-sm text-gray-600">
                                Reason: {{ $notification->data['reason'] }}
                            </p>
                        @endif

                        <p class="mt-3 text-xs text-gray-400">
                            {{ $notification->created_at->diffForHumans() }}
                        </p>

                        <div class="mt-4 flex flex-wrap gap-4">

                            @if(
                                in_array(
                                    $notification->data['type'] ?? null,
                                    ['account', 'kyc'],
                                    true
                                )
                            )
                                <a
                                    href="{{ ($notification->data['type'] ?? '') === 'kyc'
                                        ? route('customer.kyc.show')
                                        : route('dashboard') }}"
                                    class="text-sm font-semibold text-emerald-700"
                                >
                                    View Details
                                </a>
                            @endif

                            @if(is_null($notification->read_at))
                                <form method="POST"
                                      action="{{ route('customer.notifications.read', $notification->id) }}">
                                    @csrf
                                    @method('PATCH')

                                    <button
                                        type="submit"
                                        class="text-sm font-semibold text-gray-600 hover:text-gray-900"
                                    >
                                        Mark as Read
                                    </button>
                                </form>
                            @endif

                        </div>

                    </div>
                </div>
            </div>

        @empty

            <div class="px-6 py-16 text-center">
                <div class="text-4xl">🔔</div>

                <h3 class="mt-4 font-semibold text-gray-900">
                    No notifications yet
                </h3>

                <p class="mt-2 text-sm text-gray-500">
                    Important account updates will appear here.
                </p>
            </div>

        @endforelse

    </div>

    {{ $notifications->links() }}

</div>

@endsection
