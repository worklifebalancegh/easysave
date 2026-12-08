
@extends('layouts.admin')

@section('content')
<div class="mx-auto max-w-3xl space-y-6">

    <div>
        <h1 class="text-2xl font-bold">
            Import Financial Statement
        </h1>

        <p class="mt-1 text-sm text-gray-500">
            Upload official external financial evidence.
        </p>
    </div>

    @if($errors->any())
        <div class="rounded-lg border border-red-200 p-4 text-sm text-red-700">
            @foreach($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    <form method="POST"
          enctype="multipart/form-data"
          action="{{ route('admin.finance.external.statements.store') }}"
          class="space-y-6 rounded-xl border bg-white p-6">

        @csrf

        <div>
            <label class="mb-2 block text-sm font-medium">
                External Financial Account
            </label>

            <select name="external_financial_account_id"
                    required
                    class="w-full rounded-lg border-gray-300">

                <option value="">Select account</option>

                @foreach($accounts as $account)
                    <option value="{{ $account->id }}"
                        @selected(old('external_financial_account_id') == $account->id)>
                        {{ $account->account_name }}
                        — {{ $account->account_identifier_masked }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="mb-2 block text-sm font-medium">
                    First Statement Date
                </label>

                <input type="date"
                       name="period_start"
                       value="{{ old('period_start') }}"
                       required
                       class="w-full rounded-lg border-gray-300">
            </div>

            <div>
                <label class="mb-2 block text-sm font-medium">
                    Last Statement Date (Inclusive)
                </label>

                <input type="date"
                       name="period_end"
                       value="{{ old('period_end') }}"
                       required
                       class="w-full rounded-lg border-gray-300">
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="mb-2 block text-sm font-medium">
                    Opening Balance (GHS)
                </label>

                <input type="text"
                       inputmode="decimal"
                       name="opening_balance"
                       value="{{ old('opening_balance') }}"
                       placeholder="0.00"
                       required
                       class="w-full rounded-lg border-gray-300">
            </div>

            <div>
                <label class="mb-2 block text-sm font-medium">
                    Closing Balance (GHS)
                </label>

                <input type="text"
                       inputmode="decimal"
                       name="closing_balance"
                       value="{{ old('closing_balance') }}"
                       placeholder="0.00"
                       required
                       class="w-full rounded-lg border-gray-300">
            </div>
        </div>

        <div>
            <label class="mb-2 block text-sm font-medium">
                Statement CSV File
            </label>

            <input type="file"
                   name="statement_file"
                   accept=".csv"
                   required
                   class="w-full rounded-lg border p-3">

            <p class="mt-2 text-xs text-gray-500">
                Normalized CSV format. Maximum file size: 20 MB.
            </p>
        </div>

        <div class="rounded-lg bg-gray-50 p-4 text-sm text-gray-600">
            Importing a statement does not post any financial
            transactions. All statements require independent verification.
        </div>

        <button type="submit"
                class="w-full rounded-lg bg-emerald-700 px-5 py-3 font-semibold text-white">
            Import for Verification
        </button>

    </form>
</div>
@endsection
