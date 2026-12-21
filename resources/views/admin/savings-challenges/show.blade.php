
@extends('layouts.admin')

@section('title', 'Review Savings Challenge')
@section('page_heading', 'Savings Challenge Review')

@section('content')

<div class="space-y-6">

    <a href="{{ route('admin.savings-challenges.index') }}"
       class="text-sm font-semibold text-emerald-700">
        ← Back to Savings Challenges
    </a>

    <div class="grid gap-6 lg:grid-cols-3">

        <div class="space-y-6 lg:col-span-2">

            <section class="rounded-2xl border bg-white p-6">
                <h2 class="text-xl font-bold">{{ $challenge->name }}</h2>

                <p class="mt-2 text-sm text-slate-500">
                    {{ $challenge->challenge_code }}
                </p>

                <dl class="mt-6 grid gap-4 sm:grid-cols-2">
                    <div>
                        <dt class="text-xs text-slate-500">Customer</dt>
                        <dd class="font-semibold">
                            {{ $challenge->user->name }}
                        </dd>
                    </div>

                    <div>
                        <dt class="text-xs text-slate-500">Product</dt>
                        <dd class="font-semibold">
                            {{ $challenge->product->name }}
                        </dd>
                    </div>

                    <div>
                        <dt class="text-xs text-slate-500">Savings Target</dt>
                        <dd class="font-semibold">
                            GHS {{ number_format($challenge->target_amount, 2) }}
                        </dd>
                    </div>

                    <div>
                        <dt class="text-xs text-slate-500">Status</dt>
                        <dd class="font-semibold capitalize">
                          {{ ucwords(str_replace(
                            '_',
                            ' ',
                            $challenge->status->value
                          )) }}
                        </dd>
                    </div>
                </dl>
            </section>

            @can('savings-maturity.view')

                <a href="{{ route(
                    'admin.savings-maturity.show',
                    $challenge
                ) }}"
                   class="inline-flex rounded-xl border
                          px-5 py-3 text-sm font-semibold
                          text-emerald-700">

                    Review Maturity & Payout Eligibility

                </a>

            @endcan

            @include(
                'admin.savings-challenges.partials.monitoring'
            )

            @include(
    'admin.savings-challenges.partials.manual-completion'
)

            <section class="rounded-2xl border bg-white p-6">
                <h3 class="text-lg font-bold">Customer Agreement</h3>

                @if($challenge->acceptance)
                    <p class="mt-3 text-sm">
                        Accepted:
                        {{ $challenge->acceptance->accepted_at->format('d M Y H:i') }}
                    </p>

                    <p class="mt-2 text-sm">
                        Version:
                        {{ $challenge->acceptance->agreement->version }}
                    </p>

                    <div class="mt-5 max-h-72 overflow-auto whitespace-pre-wrap rounded-xl bg-slate-50 p-4 text-sm">{{ $challenge->acceptance->agreement->content }}</div>
                @else
                    <p class="mt-3 text-sm text-red-600">
                        No customer acceptance record found.
                    </p>
                @endif
            </section>

            <section class="overflow-hidden rounded-2xl border bg-white">
                <div class="border-b p-6">
                    <h3 class="text-lg font-bold">Contribution Schedule</h3>
                </div>

                <div class="max-h-96 overflow-auto">
                    <table class="min-w-full text-left text-sm">
                        <thead class="sticky top-0 bg-slate-50">
                            <tr>
                                <th class="px-5 py-3">Period</th>
                                <th class="px-5 py-3">Due Date</th>
                                <th class="px-5 py-3">Amount</th>
                            </tr>
                        </thead>

                        <tbody class="divide-y">
                            @foreach($challenge->schedules as $schedule)
                                <tr>
                                    <td class="px-5 py-3">
                                        {{ $schedule->period_number }}
                                    </td>
                                    <td class="px-5 py-3">
                                        {{ $schedule->due_date->format('d M Y') }}
                                    </td>
                                    <td class="px-5 py-3">
                                        GHS {{ number_format($schedule->expected_amount, 2) }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

        </div>

        @can('payments.view')

            @include(
                'admin.savings-challenges.partials.allocations'
            )

        @endcan

        <aside class="space-y-5">

            <div class="rounded-2xl border bg-white p-6">
                <h3 class="font-bold">Customer Eligibility</h3>

                <p class="mt-4 text-sm">
                    Account:
                    <strong class="capitalize">
                        {{ $challenge->user->account_status }}
                    </strong>
                </p>

                <p class="mt-3 text-sm">
                    KYC:
                    <strong class="capitalize">
                        {{ $challenge->user->customerProfile?->kyc_status ?? 'Unverified' }}
                    </strong>
                </p>
            </div>

            @if($challenge->status === \App\Enums\SavingsChallengeStatus::Pending)

                @can('savings-challenges.activate')
                    <form
                        method="POST"
                        action="{{ route('admin.savings-challenges.activate', $challenge) }}"
                        class="rounded-2xl border bg-white p-6"
                    >
                        @csrf
                        @method('PATCH')

                        <h3 class="font-bold">Activate Challenge</h3>

                        <p class="mt-3 text-sm text-slate-500">
                            Confirm eligibility, agreement acceptance and
                            contribution schedule before activation.
                        </p>

                        <button
                            type="submit"
                            class="mt-5 w-full rounded-xl bg-emerald-600 px-4 py-3 text-sm font-semibold text-white"
                        >
                            Approve Enrollment
                        </button>
                    </form>
                @endcan

                @can('savings-challenges.reject')
                    <form
                        method="POST"
                        action="{{ route('admin.savings-challenges.reject', $challenge) }}"
                        class="rounded-2xl border bg-white p-6"
                    >
                        @csrf
                        @method('PATCH')

                        <h3 class="font-bold">Reject Challenge</h3>

                        <textarea
                            name="reason"
                            required
                            minlength="10"
                            maxlength="1000"
                            rows="4"
                            placeholder="Reason for rejection"
                            class="mt-4 w-full rounded-xl border border-slate-300 p-3 text-sm"
                        ></textarea>

                        <button
                            type="submit"
                            class="mt-4 w-full rounded-xl bg-red-600 px-4 py-3 text-sm font-semibold text-white"
                        >
                            Reject Challenge
                        </button>
                    </form>
                @endcan

            @endif

        </aside>

    </div>

</div>

@endsection
