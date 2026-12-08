
@extends('layouts.admin')

@section('content')
<div class="mx-auto max-w-5xl space-y-6">

    <div>
        <h1 class="text-2xl font-bold">
            Matching Proposal
        </h1>

        <p class="text-sm text-gray-500">
            {{ $proposal->proposal_reference }}
        </p>
    </div>

    <div class="grid gap-5 md:grid-cols-2">

        <div class="space-y-3 rounded-xl border bg-white p-6">
            <h2 class="font-semibold">External Evidence</h2>

            <p class="text-2xl font-bold text-emerald-700">
                GHS {{ $proposal->transaction->amount }}
            </p>

            <p>
                Account:
                {{ $proposal->transaction->account->account_name }}
            </p>

            <p>
                Reference:
                {{ $proposal->transaction->provider_transaction_id }}
            </p>

            <p>
                Direction:
                {{ $proposal->transaction->direction->value }}
            </p>

            <p>
                Statement status:
                {{ $proposal->transaction->statement->status->value }}
            </p>
        </div>

        <div class="space-y-3 rounded-xl border bg-white p-6">
            <h2 class="font-semibold">General Ledger Evidence</h2>

            <p class="text-2xl font-bold">
                GHS {{ $proposal->ledgerEntry->amount }}
            </p>

            <p>
                Ledger Entry:
                #{{ $proposal->ledger_entry_id }}
            </p>

            <p>
                Journal:
                #{{ $proposal->ledgerEntry->ledger_transaction_id }}
            </p>

            <p>
                Accounting side:
                {{ $proposal->ledgerEntry->side }}
            </p>
        </div>

    </div>

    <div class="space-y-4 rounded-xl border bg-white p-6">

        <h2 class="font-semibold">Proposal Information</h2>

        <p>Status: {{ $proposal->status->label() }}</p>

        <p>Proposed by: {{ $proposal->proposer->name }}</p>

        <p>
            Proposed at:
            {{ $proposal->proposed_at->format('d M Y H:i') }}
        </p>

        <div class="whitespace-pre-wrap rounded-lg bg-gray-50 p-4 text-sm">{{ $proposal->proposal_notes }}</div>

        @if($proposal->reviewer)
            <p>Reviewed by: {{ $proposal->reviewer->name }}</p>

            <p>
                Reviewed at:
                {{ $proposal->reviewed_at?->format('d M Y H:i') }}
            </p>

            <div class="whitespace-pre-wrap rounded-lg bg-gray-50 p-4 text-sm">{{ $proposal->review_notes }}</div>
        @endif

    </div>

    @can('finance.external-matches.verify')

        @if(
            $proposal->status->value === 'pending'
            && (int) $proposal->proposed_by !== (int) auth()->id()
        )

            <div class="rounded-xl border bg-white p-6"
                 x-data="{ decision: 'approve' }">

                <h2 class="mb-4 font-semibold">
                    Independent Review
                </h2>

                <form method="POST"
                      :action="decision === 'approve'
                        ? @js(route('admin.finance.external.matches.approve', $proposal))
                        : @js(route('admin.finance.external.matches.reject', $proposal))"
                      class="space-y-4">

                    @csrf

                    <div class="flex gap-5">
                        <label class="flex items-center gap-2">
                            <input type="radio"
                                   x-model="decision"
                                   value="approve">
                            Approve
                        </label>

                        <label class="flex items-center gap-2">
                            <input type="radio"
                                   x-model="decision"
                                   value="reject">
                            Reject
                        </label>
                    </div>

                    <textarea name="notes"
                              required
                              minlength="20"
                              rows="5"
                              placeholder="Document your independent review..."
                              class="w-full rounded-lg border-gray-300"></textarea>

                    <button type="submit"
                            :class="decision === 'approve'
                                ? 'bg-emerald-700'
                                : 'bg-red-700'"
                            class="rounded-lg px-5 py-3 font-semibold text-white"
                            x-text="decision === 'approve'
                                ? 'Approve Transaction Match'
                                : 'Reject Matching Proposal'">
                    </button>
                </form>
            </div>

        @endif

    @endcan
</div>
@endsection
