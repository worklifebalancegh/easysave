@extends('layouts.admin')

@section('title', 'Profile Corrections')
@section('page_heading', 'Profile Corrections')

@section('content')

<div class="space-y-6">

    <div>

        <h2 class="text-2xl font-bold">
            Customer Profile Corrections
        </h2>

        <p class="mt-1 text-sm text-slate-500">

            Review requests to change registered
            customer information.

        </p>

    </div>

    <div class="grid gap-4 sm:grid-cols-3">

        @foreach([
            'pending' => 'Pending Requests',
            'approved' => 'Approved Requests',
            'rejected' => 'Rejected Requests',
        ] as $status => $label)

            <a href="{{ route(
                    'admin.profile-corrections.index',
                    ['status' => $status]
                ) }}"
               class="rounded-2xl border bg-white p-5">

                <p class="text-sm text-slate-500">

                    {{ $label }}

                </p>

                <p class="mt-2 text-3xl font-bold">

                    {{ $counts[$status] ?? 0 }}

                </p>

            </a>

        @endforeach

    </div>

    <form method="GET"
          class="flex flex-wrap items-end gap-3">

        <div>

            <label class="mb-2 block text-sm font-semibold">
                Request Status
            </label>

            <select name="status"
                    class="rounded-xl border-slate-300">

                <option value="">All Requests</option>

                @foreach([
                    'pending',
                    'approved',
                    'rejected',
                ] as $status)

                    <option value="{{ $status }}"
                        @selected(request('status') === $status)>

                        {{ ucfirst($status) }}

                    </option>

                @endforeach

            </select>

        </div>

        <button class="rounded-xl bg-slate-900
                       px-5 py-2.5 text-sm text-white">

            Filter

        </button>

    </form>

    <div class="overflow-x-auto rounded-2xl border bg-white">

        <table class="w-full text-left text-sm">

            <thead class="bg-slate-50 text-slate-600">

                <tr>
                    <th class="p-4">Customer</th>
                    <th class="p-4">Correction Field</th>
                    <th class="p-4">Submitted</th>
                    <th class="p-4">Status</th>
                    <th class="p-4">Action</th>
                </tr>

            </thead>

            <tbody class="divide-y">

                @forelse($corrections as $correction)

                    <tr>

                        <td class="p-4">

                            <p class="font-semibold">

                                {{ $correction->user->name }}

                            </p>

                            <p class="text-xs text-slate-500">

                                {{ $correction->user->email }}

                            </p>

                        </td>

                        <td class="p-4">

                            {{ $correction->field_label }}

                        </td>

                        <td class="p-4">

                            {{ $correction->created_at
                                ->format('d M Y') }}

                        </td>

                        <td class="p-4">

                            {{ $correction->status_label }}

                        </td>

                        <td class="p-4">

                            <a href="{{ route(
                                    'admin.profile-corrections.show',
                                    $correction
                                ) }}"
                               class="font-semibold text-emerald-700">

                                View Request

                            </a>

                        </td>

                    </tr>

                @empty

                    <tr>

                        <td colspan="5"
                            class="p-10 text-center text-slate-500">

                            No correction requests found.

                        </td>

                    </tr>

                @endforelse

            </tbody>

        </table>

    </div>

    {{ $corrections->links() }}

</div>

@endsection
