
@extends('layouts.admin')

@section('content')
<div class="mx-auto max-w-5xl space-y-6">

    <div>
        <a href="{{ route('admin.finance.external.accounts.index') }}"
           class="text-sm text-emerald-700">
            &larr; Financial Accounts
        </a>

        <h1 class="mt-3 text-2xl font-bold">
            {{ $account->account_name }}
        </h1>

        <p class="text-sm text-gray-500">
            {{ $account->account_code }}
        </p>
    </div>

    @if(session('success'))
        <div class="rounded-lg bg-emerald-50 p-4 text-emerald-800">
            {{ session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div class="rounded-lg bg-red-50 p-4 text-red-700">
            {{ $errors->first() }}
        </div>
    @endif

    <div class="grid gap-4 rounded-xl border bg-white p-6 md:grid-cols-3">

        @foreach([
            'Provider' => $account->provider,
            'Account Type' => $account->account_type,
            'Identifier' => $account->account_identifier_masked,
            'GL Account' => $account->ledgerAccount->code,
            'Currency' => $account->currency,
            'Status' => ucfirst($account->status),
            'Registered By' => $account->creator?->name,
            'Verified By' => $account->verifier?->name,
            'Verified At' => $account->verified_at?->format('d M Y H:i'),
        ] as $label => $value)

            <div>
                <p class="text-xs text-gray-500">{{ $label }}</p>
                <p class="mt-1 font-medium">{{ $value ?? '—' }}</p>
            </div>

        @endforeach

    </div>

    @can('finance.external-accounts.verify')

        @if(
            $account->status === 'pending'
            && (int) $account->created_by !== (int) auth()->id()
        )

            <form method="POST"
                  action="{{ route(
                      'admin.finance.external.accounts.verify',
                      $account
                  ) }}"
                  class="space-y-4 rounded-xl border bg-white p-6">

                @csrf

                <h2 class="font-semibold">
                    Independent Account Verification
                </h2>

                <input type="text"
                       name="account_identifier"
                       autocomplete="off"
                       required
                       placeholder="Independently confirmed account number"
                       class="w-full rounded-lg border-gray-300">

                <textarea name="notes"
                          required
                          minlength="20"
                          maxlength="3000"
                          rows="4"
                          placeholder="Document independent verification evidence"
                          class="w-full rounded-lg border-gray-300"></textarea>

                <button class="rounded-lg bg-emerald-700 px-5 py-2 text-white">
                    Verify and Activate Account
                </button>

            </form>

        @endif

    @endcan

    @php
        $actions = match($account->status) {
            'pending' => [
                'reject' => 'finance.external-accounts.verify',
            ],

            'active' => [
                'suspend' => 'finance.external-accounts.suspend',
            ],

            'suspended' => [
                'reactivate' => 'finance.external-accounts.reactivate',
            ],

            default => [],
        };

        $actions = array_filter(
            $actions,
            fn ($permission) => auth()->user()->can($permission)
        );
    @endphp

    @if(count($actions))

        <form method="POST"
              action="{{ route(
                  'admin.finance.external.accounts.transition',
                  $account
              ) }}"
              class="space-y-4 rounded-xl border bg-white p-6">

            @csrf

            <h2 class="font-semibold">Account Management</h2>

            <select name="decision"
                    required
                    class="w-full rounded-lg border-gray-300">

                @foreach($actions as $action => $permission)
                    <option value="{{ $action }}">
                        {{ ucfirst($action) }} Account
                    </option>
                @endforeach

            </select>

            <textarea name="reason"
                      required
                      minlength="20"
                      maxlength="3000"
                      rows="4"
                      placeholder="Provide a detailed reason for this action"
                      class="w-full rounded-lg border-gray-300"></textarea>

            <button class="rounded-lg bg-gray-900 px-5 py-2 text-white">
                Submit Account Action
            </button>

        </form>

    @endif

    <div class="overflow-hidden rounded-xl border bg-white">

        <h2 class="border-b p-5 font-semibold">
            Account Review History
        </h2>

        <div class="divide-y">

            @forelse($reviews as $review)

                <div class="space-y-2 p-5">

                    <div class="flex justify-between gap-4">

                        <p class="font-semibold">
                            {{ ucfirst($review->decision) }}
                        </p>

                        <p class="text-xs text-gray-500">
                            {{ $review->created_at->format('d M Y H:i') }}
                        </p>

                    </div>

                    <p class="text-sm text-gray-500">
                        Reviewed by {{ $review->reviewer?->name }}
                    </p>

                    <p class="whitespace-pre-wrap text-sm">
                        {{ $review->notes }}
                    </p>

                </div>

            @empty

                <p class="p-8 text-center text-sm text-gray-500">
                    No account reviews recorded.
                </p>

            @endforelse

        </div>

        <div class="border-t p-4">
            {{ $reviews->links() }}
        </div>

    </div>

</div>
@endsection
