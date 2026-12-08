
@extends('layouts.customer')

@section('title', 'My Savings')
@section('page_heading', 'My Savings')

@section('dashboard-content')

<div class="space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-4">

        <div>
            <h2 class="text-2xl font-bold text-slate-900">
                My Savings Challenges
            </h2>

            <p class="mt-1 text-sm text-slate-500">
                Manage your savings plans and track your progress.
            </p>
        </div>

        <a href="{{ route('customer.savings-products.index') }}"
           class="rounded-xl bg-emerald-600 px-5 py-3
                  text-sm font-semibold text-white">

            + New Challenge

        </a>

    </div>


    {{-- Filters --}}

    <form method="GET"
          action="{{ route('customer.savings.index') }}"
          class="flex flex-wrap items-end gap-3
                 rounded-2xl border bg-white p-4">

        <div class="min-w-0 flex-1">

            <label for="search"
                   class="mb-1 block text-xs font-medium text-slate-600">
                Search Challenges
            </label>

            <input type="search"
                   id="search"
                   name="search"
                   value="{{ request('search') }}"
                   placeholder="Name or challenge code"
                   class="w-full rounded-xl border-slate-300
                          text-sm focus:border-emerald-500
                          focus:ring-emerald-500">

        </div>

        <div>

            <label for="status"
                   class="mb-1 block text-xs font-medium text-slate-600">
                Status
            </label>

            <select name="status"
                    id="status"
                    class="rounded-xl border-slate-300 text-sm">

                <option value="">All Statuses</option>

                @foreach($statuses as $status)

                    <option value="{{ $status }}"
                        @selected(request('status') === $status)>

                        {{ ucwords(str_replace('_', ' ', $status)) }}

                    </option>

                @endforeach

            </select>

        </div>

        <button type="submit"
                class="rounded-xl bg-slate-900 px-5 py-2.5
                       text-sm font-semibold text-white">

            Filter

        </button>

        <a href="{{ route('customer.savings.index') }}"
           class="rounded-xl border px-4 py-2.5 text-sm">

            Reset

        </a>

    </form>


    <p class="text-sm text-slate-500">
        {{ $challenges->total() }} savings challenges found
    </p>


    {{-- Savings Cards --}}

    <div class="grid gap-5 md:grid-cols-2 xl:grid-cols-3">

        @forelse($challenges as $challenge)

            @include('customer.partials.challenge-card', [
                'challenge' => $challenge
            ])

        @empty

            <div class="rounded-2xl border bg-white p-10
                        text-center md:col-span-2 xl:col-span-3">

                <h3 class="font-bold">
                    No Savings Challenges Found
                </h3>

                <p class="mt-2 text-sm text-slate-500">
                    Try changing your filters or explore a new savings plan.
                </p>

                <a href="{{ route('customer.savings-products.index') }}"
                   class="mt-5 inline-flex rounded-xl
                          bg-emerald-600 px-5 py-3
                          text-sm font-semibold text-white">

                    Explore Savings Plans

                </a>

            </div>

        @endforelse

    </div>

    {{ $challenges->links() }}

</div>

@endsection
