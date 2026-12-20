
@extends('layouts.customer')

@section('title', 'My Payouts')

@section('dashboard-content')

<div class="space-y-6">

    <section class="rounded-2xl bg-emerald-900 p-6 text-white">

        <h1 class="text-2xl font-bold">My Payouts</h1>

        <p class="mt-2 text-sm text-emerald-100">

            Request and track your matured savings payouts.

        </p>

    </section>

    @if(session('success'))

        <div class="rounded-xl bg-emerald-50 p-4
                    text-sm text-emerald-800">

            {{ session('success') }}

        </div>

    @endif

    <section class="space-y-4">

        <h2 class="text-lg font-bold">
            Savings Available for Assessment
        </h2>

        <p class="text-sm text-slate-500">

            Each challenge must pass financial and identity
            verification before a payout can be requested.

        </p>

        <div class="grid gap-4 md:grid-cols-2">

            @forelse($challenges as $challenge)

                <article class="rounded-2xl border bg-white p-5">

                    <h3 class="font-semibold">

                        {{ $challenge->name }}

                    </h3>

                    <p class="mt-1 text-xs text-slate-500">

                        Maturity:

                        {{ $challenge->maturity
                            ->maturity_date->format('d M Y') }}

                    </p>

                    <p class="mt-4 text-xs text-slate-500">
                        Recorded Contributions
                    </p>

                    <p class="mt-1 text-2xl font-bold">

                        GHS {{ number_format(
                            $challenge->total_contributed,
                            2
                        ) }}

                    </p>

                    @if(config('payouts.requests_enabled'))

                        <a href="{{ route(
                            'customer.payouts.create',
                            $challenge
                        ) }}"
                           class="mt-5 block rounded-xl
                                  bg-emerald-700 px-4 py-3
                                  text-center text-sm
                                  font-semibold text-white">

                            Assess & Request Payout

                        </a>

                    @else

                        <p class="mt-4 text-sm text-slate-500">

                            Payout request submissions are
                            currently unavailable.

                        </p>

                    @endif

                </article>

            @empty

                <div class="rounded-xl border border-dashed p-6
                            text-sm text-slate-500">

                    No matured savings challenges are
                    currently available for assessment.

                </div>

            @endforelse

        </div>

        {{ $challenges->links() }}

    </section>

    <section class="rounded-2xl border bg-white p-5">

        <h2 class="text-lg font-bold">
            Payout History
        </h2>

        <form method="GET" class="mt-4 flex gap-2">

            <select name="status"
                    class="rounded-xl border-slate-300 text-sm">

                <option value="">All statuses</option>

                @foreach(
                    \App\Enums\SavingsPayoutStatus::cases()
                    as $status
                )

                    <option value="{{ $status->value }}"
                        @selected(
                            request('status') === $status->value
                        )>

                        {{ $status->label() }}

                    </option>

                @endforeach

            </select>

            <button class="rounded-xl border px-4 py-2 text-sm">
                Filter
            </button>

        </form>

        <div class="mt-4 divide-y">

            @forelse($payouts as $payout)

                <a href="{{ route(
                    'customer.payouts.show',
                    $payout
                ) }}"
                   class="flex items-center justify-between
                          gap-4 py-4">

                    <div>

                        <p class="font-semibold">

                            {{ $payout->challenge->name }}

                        </p>

                        <p class="mt-1 text-xs text-slate-500">

                            {{ $payout->requested_at
                                ->timezone('Africa/Accra')
                                ->format('d M Y') }}

                        </p>

                        <p class="mt-1 text-xs font-medium">

                            {{ $payout->status->label() }}

                        </p>

                    </div>

                    <p class="font-bold">

                        GHS {{ number_format(
                            $payout->net_amount,
                            2
                        ) }}

                    </p>

                </a>

            @empty

                <p class="py-6 text-sm text-slate-500">
                    You have no payout requests.
                </p>

            @endforelse

        </div>

        {{ $payouts->links() }}

    </section>

</div>

@endsection
