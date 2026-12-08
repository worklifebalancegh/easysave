
@extends('layouts.admin')

@section('content')
<div class="space-y-6">

    <div>
        <h1 class="text-2xl font-bold">
            Transaction Matching
        </h1>

        <p class="mt-1 text-sm text-gray-500">
            Review external transaction matching proposals.
        </p>
    </div>

    <div class="flex flex-wrap gap-2">

        @foreach([
            '' => 'All Proposals',
            'pending' => 'Pending Approval',
            'approved' => 'Approved',
            'rejected' => 'Rejected',
        ] as $status => $label)

            <a href="{{ route(
                'admin.finance.external.matches.index',
                ['status' => $status]
            ) }}"
               class="rounded-lg px-4 py-2 text-sm font-medium
               {{ request('status', '') === $status
                   ? 'bg-emerald-700 text-white'
                   : 'border bg-white text-gray-700' }}">

                {{ $label }}

            </a>

        @endforeach

    </div>

    <div class="overflow-hidden rounded-xl border bg-white">

        <div class="overflow-x-auto">

            <table class="w-full text-left text-sm">

                <thead class="bg-gray-50">
                    <tr>
                        <th class="p-4">Transaction</th>
                        <th class="p-4">Account</th>
                        <th class="p-4">Amount</th>
                        <th class="p-4">Proposed By</th>
                        <th class="p-4">Submitted</th>
                        <th class="p-4">Status</th>
                        <th class="p-4">Action</th>
                    </tr>
                </thead>

                <tbody class="divide-y">

                    @forelse($proposals as $proposal)

                        @php
                            $canReview =
                                auth()->user()->can(
                                    'finance.external-matches.verify'
                                )
                                && $proposal->status->value === 'pending'
                                && (int) $proposal->proposed_by
                                    !== (int) auth()->id();
                        @endphp

                        <tr>

                            <td class="p-4">
                                <p class="font-medium">
                                    {{ $proposal->transaction->provider_transaction_id }}
                                </p>

                                <p class="text-xs text-gray-500">
                                    GL Entry #{{ $proposal->ledger_entry_id }}
                                </p>
                            </td>

                            <td class="p-4">
                                {{ $proposal->transaction->account->account_name }}
                            </td>

                            <td class="whitespace-nowrap p-4 font-semibold">
                                GHS {{ $proposal->proposed_amount }}
                            </td>

                            <td class="p-4">
                                {{ $proposal->proposer->name }}
                            </td>

                            <td class="whitespace-nowrap p-4">
                                {{ $proposal->proposed_at->format('d M Y H:i') }}
                            </td>

                            <td class="p-4">
                                {{ $proposal->status->label() }}
                            </td>

                            <td class="p-4">

                                <a href="{{ route(
                                    'admin.finance.external.matches.show',
                                    $proposal
                                ) }}"
                                   class="rounded-lg px-3 py-2 text-xs font-medium
                                   {{ $canReview
                                       ? 'bg-emerald-700 text-white'
                                       : 'border text-gray-700' }}">

                                    {{ $canReview ? 'Review' : 'View' }}

                                </a>

                            </td>

                        </tr>

                    @empty

                        <tr>
                            <td colspan="7"
                                class="p-10 text-center text-gray-500">

                                No matching proposals found.

                            </td>
                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

        <div class="border-t p-4">
            {{ $proposals->links() }}
        </div>

    </div>

</div>
@endsection
