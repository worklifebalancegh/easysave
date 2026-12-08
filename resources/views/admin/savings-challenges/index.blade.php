
@extends('layouts.admin')

@section('title', 'Savings Challenges')
@section('page_heading', 'Savings Challenge Management')

@section('content')

<div class="space-y-6">

    <div class="rounded-2xl border border-slate-200 bg-white p-6">
        <h2 class="text-xl font-bold">Customer Savings Challenges</h2>
        <p class="mt-2 text-sm text-slate-500">
            Review enrollment requests and monitor challenge statuses.
        </p>
    </div>

    <div class="flex flex-wrap gap-2">
        @foreach([
            '' => 'All',
            \App\Enums\SavingsChallengeStatus::Pending->value => 'Pending',
            \App\Enums\SavingsChallengeStatus::PendingPayment->value => 'Pending Payment',
            \App\Enums\SavingsChallengeStatus::Active->value => 'Active',
            \App\Enums\SavingsChallengeStatus::Completed->value => 'Completed',
            \App\Enums\SavingsChallengeStatus::Rejected->value => 'Rejected',
            \App\Enums\SavingsChallengeStatus::Cancelled->value => 'Cancelled',
            \App\Enums\SavingsChallengeStatus::Suspended->value => 'Suspended',
        ] as $value => $label)
            <a
                href="{{ route('admin.savings-challenges.index', $value ? ['status' => $value] : []) }}"
                class="rounded-lg border px-4 py-2 text-sm font-semibold
                    {{ request('status', '') === $value
                        ? 'border-emerald-600 bg-emerald-50 text-emerald-700'
                        : 'border-slate-200 bg-white text-slate-600' }}"
            >
                {{ $label }}
            </a>
        @endforeach
    </div>


    <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white">
        <table class="min-w-full text-left text-sm">
            <thead class="bg-slate-50 text-slate-500">
                <tr>
                    <th class="px-5 py-4">Challenge</th>
                    <th class="px-5 py-4">Customer</th>
                    <th class="px-5 py-4">Target</th>
                    <th class="px-5 py-4">Start</th>
                    <th class="px-5 py-4">Status</th>
                    <th class="px-5 py-4">Action</th>
                </tr>
            </thead>

            <tbody class="divide-y divide-slate-100">
                @forelse($challenges as $challenge)
                    <tr>
                        <td class="px-5 py-4">
                            <p class="font-semibold">
                                {{ $challenge->name }}
                            </p>
                            <p class="text-xs text-slate-500">
                                {{ $challenge->challenge_code }}
                            </p>
                        </td>

                        <td class="px-5 py-4">
                            {{ $challenge->user->name }}
                        </td>

                        <td class="px-5 py-4 font-semibold">
                            GHS {{ number_format($challenge->target_amount, 2) }}
                        </td>

                        <td class="px-5 py-4">
                            {{ $challenge->start_date->format('d M Y') }}
                        </td>

                        <td class="px-5 py-4">
                            {{ $challenge->status }}
                        </td>

                        <td class="px-5 py-4">
                            <a
                                href="{{ route('admin.savings-challenges.show', $challenge) }}"
                                class="font-semibold text-emerald-700"
                            >
                                Review
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-5 py-10 text-center text-slate-500">
                            No savings challenges found.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $challenges->links() }}

</div>

@endsection
