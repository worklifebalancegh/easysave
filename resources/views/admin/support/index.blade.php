
@extends('layouts.support')

@section('title', 'Support Management')

@section('content')

<div class="space-y-6">

    <div>
        <h1 class="text-2xl font-bold">Support Management</h1>
        <p class="mt-1 text-sm text-slate-500">
            Manage customer enquiries and complaints.
        </p>
    </div>

    <div class="grid grid-cols-2 gap-4 lg:grid-cols-5">

        @foreach(\App\Enums\SupportTicketStatus::cases() as $status)

            <a href="{{ route('admin.support.index', [
                'status' => $status->value
            ]) }}"
               class="rounded-2xl border bg-white p-5">

                <p class="text-xs text-slate-500">
                    {{ $status->label() }}
                </p>

                <p class="mt-2 text-2xl font-bold text-emerald-800">
                    {{ $summary[$status->value] ?? 0 }}
                </p>

            </a>

        @endforeach

    </div>

    <section class="rounded-2xl border bg-white p-5">

        <form method="GET"
              class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">

            <input name="search"
                   value="{{ request('search') }}"
                   placeholder="Ticket number or subject"
                   class="rounded-xl border-slate-300">

            <select name="status" class="rounded-xl border-slate-300">

                <option value="">All statuses</option>

                @foreach(\App\Enums\SupportTicketStatus::cases() as $status)

                    <option value="{{ $status->value }}"
                        @selected(request('status') === $status->value)>
                        {{ $status->label() }}
                    </option>

                @endforeach

            </select>

            <select name="priority" class="rounded-xl border-slate-300">

                <option value="">All priorities</option>

                @foreach(config('support.priorities') as $key => $label)

                    <option value="{{ $key }}"
                        @selected(request('priority') === $key)>
                        {{ $label }}
                    </option>

                @endforeach

            </select>

            <select name="category" class="rounded-xl border-slate-300">

                <option value="">All categories</option>

                @foreach(config('support.categories') as $key => $label)

                    <option value="{{ $key }}"
                        @selected(request('category') === $key)>
                        {{ $label }}
                    </option>

                @endforeach

            </select>

            <button class="rounded-xl bg-emerald-700
                           px-4 py-2 text-sm text-white">
                Apply Filters
            </button>

        </form>

        <div class="mt-5 overflow-x-auto">

            <table class="w-full text-left text-sm">

                <thead class="border-b bg-slate-50 text-xs text-slate-500">

                    <tr>
                        <th class="p-3">Ticket</th>
                        <th class="p-3">Customer</th>
                        <th class="p-3">Priority</th>
                        <th class="p-3">Status</th>
                        <th class="p-3">Assigned To</th>
                        <th class="p-3">Last Activity</th>
                        <th class="p-3"></th>
                    </tr>

                </thead>

                <tbody class="divide-y">

                    @forelse($tickets as $ticket)

                        <tr>

                            <td class="p-3">

                                <p class="font-semibold">
                                    {{ $ticket->subject }}
                                </p>

                                <p class="mt-1 text-xs text-slate-500">
                                    {{ $ticket->ticket_number }}
                                </p>

                            </td>

                            <td class="p-3">
                                {{ $ticket->customer->name }}
                            </td>

                            <td class="p-3">

                                <span class="{{ $ticket->priority === 'urgent'
                                    ? 'font-bold text-red-700'
                                    : 'text-slate-700' }}">

                                    {{ ucfirst($ticket->priority) }}

                                </span>

                            </td>

                            <td class="p-3">
                                {{ $ticket->status->label() }}
                            </td>

                            <td class="p-3">
                                {{ $ticket->assignedOfficer?->name ?? 'Unassigned' }}
                            </td>

                            <td class="p-3 whitespace-nowrap">

                                {{ $ticket->last_message_at
                                    ->timezone('Africa/Accra')
                                    ->format('d M Y, H:i') }}

                            </td>

                            <td class="p-3">

                                <a href="{{ route('admin.support.show', $ticket) }}"
                                   class="font-semibold text-emerald-700">

                                    View

                                </a>

                            </td>

                        </tr>

                    @empty

                        <tr>
                            <td colspan="7" class="p-6 text-center text-slate-500">
                                No matching support tickets.
                            </td>
                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

        <div class="mt-5">
            {{ $tickets->links() }}
        </div>

    </section>

</div>

@endsection
