
@extends('layouts.payout-operations')

@section('title', 'Savings Payouts')

@section('dashboard-content')

<div class="space-y-6">

    <div>

        <h1 class="text-2xl font-bold">
            Savings Payout Management
        </h1>

        <p class="mt-1 text-sm text-slate-500">

            Monitor customer payout requests.

        </p>

    </div>


    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">

        @foreach([
            'requested' => 'Awaiting Review',
            'under_review' => 'Under Review',
            'reviewed' => 'Awaiting Approval',
            'authorized' => 'Authorized',
            'approved' => 'Funds Reserved',
            'processing' => 'Disbursement In Progress',
            'settled' => 'Settled',
            'failed' => 'Funds Restored',
            'exception' => 'Exceptions',
        ] as $status => $label)

            <a href="{{ route(
                'admin.savings-payouts.index',
                ['status' => $status]
            ) }}"
               class="rounded-2xl border bg-white p-5">

                <p class="text-xs text-slate-500">
                    {{ $label }}
                </p>

                <p class="mt-2 text-xl font-bold">

                    GHS {{ number_format(
                        $summary[$status]['amount'],
                        2
                    ) }}

                </p>

                <p class="mt-1 text-xs text-slate-500">

                    {{ $summary[$status]['count'] }}
                    requests

                </p>

            </a>

        @endforeach

    </div>


    <section class="rounded-2xl border bg-white p-5">

        <form method="GET"
              class="flex flex-wrap gap-3">

            <input type="search"
                   name="search"
                   value="{{ request('search') }}"
                   placeholder="Customer or payout reference"
                   class="flex-1 rounded-xl border-slate-300
                          text-sm">

            <select name="status"
                    class="rounded-xl border-slate-300 text-sm">

                <option value="">All Statuses</option>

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

            <button class="rounded-xl bg-slate-900
                           px-5 py-2 text-sm text-white">

                Filter

            </button>

        </form>

        <div class="mt-6 overflow-x-auto">

            <table class="w-full text-left text-sm">

                <thead class="border-b text-xs text-slate-500">

                    <tr>

                        <th class="px-3 py-3">Reference</th>

                        <th class="px-3 py-3">Customer</th>

                        <th class="px-3 py-3">Challenge</th>

                        <th class="px-3 py-3">Amount</th>

                        <th class="px-3 py-3">Requested</th>

                        <th class="px-3 py-3">Status</th>

                        <th></th>

                    </tr>

                </thead>

                <tbody class="divide-y">

                    @forelse($payouts as $payout)

                        <tr>

                            <td class="px-3 py-4 text-xs">

                                {{ $payout->reference }}

                            </td>

                            <td class="px-3 py-4 font-medium">

                                {{ $payout->user->name }}

                            </td>

                            <td class="px-3 py-4">

                                {{ $payout->challenge->name }}

                            </td>

                            <td class="whitespace-nowrap
                                       px-3 py-4 font-semibold">

                                GHS {{ number_format(
                                    $payout->net_amount,
                                    2
                                ) }}

                            </td>

                            <td class="px-3 py-4">

                                {{ $payout->requested_at
                                    ->timezone('Africa/Accra')
                                    ->format('d M Y') }}

                            </td>

                            <td class="px-3 py-4">

                                {{ $payout->status->label() }}

                            </td>

                            <td>

                              <a href="{{ route(
                                  'admin.savings-payouts.show',
                                  $payout
                              ) }}"
                                 class="rounded-lg border px-3 py-2
                                        text-xs font-semibold text-emerald-700">

                                  View Request

                              </a>

                            </td>

                        </tr>

                    @empty

                        <tr>

                            <td colspan="6"
                                class="py-10 text-center
                                       text-slate-500">

                                No payout requests found.

                            </td>

                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

        <div class="mt-5">

            {{ $payouts->links() }}

        </div>

    </section>

</div>

@endsection
