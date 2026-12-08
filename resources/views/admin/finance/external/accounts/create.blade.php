
@extends('layouts.admin')

@section('content')
<div class="mx-auto max-w-3xl space-y-6">

    <div>
        <a href="{{ route('admin.finance.external.accounts.index') }}"
           class="text-sm font-medium text-emerald-700">
            &larr; Financial Accounts
        </a>

        <h1 class="mt-3 text-2xl font-bold text-gray-900">
            Register Financial Account
        </h1>

        <p class="mt-1 text-sm text-gray-500">
            Register an official EasySaveGH bank or Mobile Money account.
        </p>
    </div>

    @if($errors->any())
        <div class="rounded-lg border border-red-200 bg-red-50 p-4">
            @foreach($errors->all() as $error)
                <p class="text-sm text-red-700">{{ $error }}</p>
            @endforeach
        </div>
    @endif

    <form method="POST"
          action="{{ route('admin.finance.external.accounts.store') }}"
          x-data="{ accountType: @js(old('account_type', 'mobile_money')) }"
          class="space-y-6 rounded-xl border bg-white p-6">

        @csrf

        <div>
            <label class="mb-2 block text-sm font-medium">
                Account Name
            </label>

            <input type="text"
                   name="account_name"
                   value="{{ old('account_name') }}"
                   placeholder="MTN MoMo - Primary"
                   maxlength="255"
                   required
                   class="w-full rounded-lg border-gray-300">
        </div>

        <div>
            <label class="mb-2 block text-sm font-medium">
                Account Type
            </label>

            <select name="account_type"
                    x-model="accountType"
                    required
                    class="w-full rounded-lg border-gray-300">

                <option value="mobile_money">Mobile Money</option>
                <option value="bank">Bank Account</option>

            </select>
        </div>

        <div>
            <label class="mb-2 block text-sm font-medium">
                Financial Service Provider
            </label>

            <input type="text"
                   name="provider"
                   value="{{ old('provider') }}"
                   placeholder="MTN, Telecel, Ecobank..."
                   required
                   maxlength="80"
                   class="w-full rounded-lg border-gray-300">
        </div>

        <div>
            <label class="mb-2 block text-sm font-medium">
                Account Number / Wallet Number
            </label>

            <input type="text"
                   name="account_identifier"
                   autocomplete="off"
                   inputmode="numeric"
                   required
                   maxlength="80"
                   class="w-full rounded-lg border-gray-300">

            <p class="mt-2 text-xs text-gray-500">
                The identifier will be masked and protected.
                It will not be displayed in full after registration.
            </p>
        </div>

        <div>
            <label class="mb-2 block text-sm font-medium">
                General Ledger Account
            </label>

            <select name="ledger_account_id"
                    required
                    class="w-full rounded-lg border-gray-300">

                <option value="">Select GL Account</option>

                @foreach($ledgerAccounts as $ledgerAccount)
                    <option value="{{ $ledgerAccount->id }}"
                        @selected(old('ledger_account_id') == $ledgerAccount->id)>

                        {{ $ledgerAccount->code }}
                        — {{ $ledgerAccount->name }}

                    </option>
                @endforeach

            </select>

            <p class="mt-2 text-xs text-gray-500">
                Each external financial account requires its own
                dedicated GHS asset account.
            </p>
        </div>

        <div x-show="accountType === 'mobile_money'" x-cloak>

            <label class="mb-2 block text-sm font-medium">
                Verified Payment Destination
            </label>

            <select name="payment_destination_id"
                    :disabled="accountType !== 'mobile_money'"
                    class="w-full rounded-lg border-gray-300">

                <option value="">No collection destination</option>

                @foreach($destinations as $destination)

                    <option value="{{ $destination->id }}"
                        @selected(
                            (int) old(
                                'payment_destination_id',
                                $selectedDestination?->id
                            ) === (int) $destination->id
                        )>

                        {{ $destination->name }}
                        — {{ $destination->phone_number }}

                    </option>

                @endforeach

            </select>

            <p class="mt-2 text-xs text-gray-500">
                Required for wallets that receive customer contributions.
            </p>
        </div>

        <div class="rounded-lg border border-amber-200 bg-amber-50 p-4">
            <h3 class="text-sm font-semibold text-amber-900">
                Independent Verification Required
            </h3>

            <p class="mt-1 text-sm text-amber-800">
                This account cannot be used for new financial postings
                until an independent finance officer verifies it.
            </p>
        </div>

        <button type="submit"
                class="w-full rounded-lg bg-emerald-700 px-5 py-3
                       font-semibold text-white hover:bg-emerald-800">

            Register for Verification

        </button>

    </form>
</div>
@endsection
