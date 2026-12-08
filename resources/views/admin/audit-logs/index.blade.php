
@extends('layouts.admin')

@section('title', 'Audit Logs')
@section('page_heading', 'Administrative Audit Logs')

@section('content')

<div class="rounded-2xl border border-slate-200 bg-white">

    <div class="border-b border-slate-100 p-6">
        <h2 class="text-lg font-bold">Administrative Activity</h2>
        <p class="mt-1 text-sm text-slate-500">
            Review account and verification decisions.
        </p>
    </div>

    <div class="overflow-x-auto">
        <table class="min-w-full text-left text-sm">

            <thead class="bg-slate-50 text-slate-500">
                <tr>
                    <th class="px-5 py-4">Administrator</th>
                    <th class="px-5 py-4">Action</th>
                    <th class="px-5 py-4">Customer</th>
                    <th class="px-5 py-4">Status Change</th>
                    <th class="px-5 py-4">Date</th>
                </tr>
            </thead>

            <tbody class="divide-y divide-slate-100">

                @forelse($logs as $log)
                    <tr>
                        <td class="px-5 py-4">
                            {{ $log->actor?->name ?? 'Unknown' }}
                        </td>

                        <td class="px-5 py-4">
                            {{ $log->action }}
                        </td>

                        <td class="px-5 py-4">
                            {{ $log->subjectUser?->name ?? 'N/A' }}
                        </td>

                        <td class="px-5 py-4">
                            {{ $log->old_values['status'] ?? '-' }}
                            →
                            {{ $log->new_values['status'] ?? '-' }}
                        </td>

                        <td class="px-5 py-4">
                            {{ $log->created_at->format('d M Y H:i') }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-5 py-10 text-center text-slate-500">
                            No audit records found.
                        </td>
                    </tr>
                @endforelse

            </tbody>
        </table>
    </div>

</div>

<div>
    {{ $logs->links() }}
</div>

@endsection
