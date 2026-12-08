
@extends('layouts.admin')

@section('title', 'Wallet Statements')
@section('page_heading', 'Wallet Statements')

@section('content')
<div class="space-y-6">

    @can('wallet-statements.manage')
    <form method="POST"
          action="{{ route('admin.wallet-statements.store') }}"
          enctype="multipart/form-data"
          class="rounded-2xl border bg-white p-6 space-y-5">
        @csrf

        <h2 class="text-lg font-bold">Upload Wallet Statement</h2>

        @if($errors->any())
            <div class="rounded-xl bg-red-50 p-4 text-sm text-red-700">
                {{ $errors->first() }}
            </div>
        @endif

        <div>
            <label class="block text-sm font-semibold mb-2">
                Receiving Account
            </label>
            <select name="payment_destination_id"
                    required
                    class="w-full rounded-xl border p-3">
                <option value="">Select Account</option>
                @foreach($destinations as $destination)
                    <option value="{{ $destination->id }}">
                        {{ $destination->name }} —
                        {{ $destination->phone_number }}
                    </option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-sm font-semibold mb-2">
                Statement Reference
            </label>
            <input name="statement_reference"
                   value="{{ old('statement_reference') }}"
                   required
                   class="w-full rounded-xl border p-3">
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="block text-sm font-semibold mb-2">
                    Period Start
                </label>
                <input type="date" name="period_start"
                       required class="w-full rounded-xl border p-3">
            </div>
            <div>
                <label class="block text-sm font-semibold mb-2">
                    Period End
                </label>
                <input type="date" name="period_end"
                       required class="w-full rounded-xl border p-3">
            </div>
        </div>

        <div>
            <label class="block text-sm font-semibold mb-2">
                Original Statement (PDF or CSV)
            </label>
            <input type="file" name="statement_file"
                   accept=".pdf,.csv"
                   required class="w-full rounded-xl border p-3">
        </div>

        <button class="rounded-xl bg-emerald-600 px-6 py-3 font-semibold text-white">
            Upload Statement
        </button>
    </form>
    @endcan

    <div class="rounded-2xl border bg-white overflow-x-auto">
        <table class="min-w-full text-left text-sm">
            <thead class="bg-slate-50">
                <tr>
                    <th class="p-4">Statement</th>
                    <th class="p-4">Receiving Account</th>
                    <th class="p-4">Period</th>
                    <th class="p-4">Credits Recorded</th>
                    <th class="p-4">Evidence</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse($batches as $batch)
                    <tr>
                        <td class="p-4">
                            {{ $batch->statement_reference }}
                        </td>
                        <td class="p-4">
                            {{ $batch->destination->name }}
                        </td>
                        <td class="p-4">
                            {{ $batch->period_start->format('d M Y') }}
                            –
                            {{ $batch->period_end->format('d M Y') }}
                        </td>
                        <td class="p-4">
                            {{ $batch->transactions_count }}
                        </td>
                        <td class="p-4">
                            @can('wallet-statements.view')
                            <a href="{{ route('admin.wallet-statements.download', $batch) }}"
                               class="font-semibold text-emerald-700">
                                Download
                            </a>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="p-8 text-center text-slate-500">
                            No wallet statements uploaded.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $batches->links() }}
</div>
@endsection
