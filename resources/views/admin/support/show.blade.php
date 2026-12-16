
@extends('layouts.support')

@section('title', 'Support Ticket')

@section('content')

<div class="space-y-6">

    <a href="{{ route('admin.support.index') }}"
       class="text-sm font-semibold text-emerald-700">

        &larr; Support Queue

    </a>

    <div class="grid gap-6 lg:grid-cols-3">

        <div class="space-y-5 lg:col-span-2">

            <section class="rounded-2xl border bg-white p-6">

                <p class="text-xs text-slate-500">
                    {{ $ticket->ticket_number }}
                </p>

                <h1 class="mt-2 text-xl font-bold">
                    {{ $ticket->subject }}
                </h1>

                <p class="mt-2 text-sm">
                    {{ $ticket->status->label() }}
                </p>

            </section>

            <section class="rounded-2xl border bg-white p-5">

                @include('support.partials.conversation', [
                    'attachmentRoute' => 'admin.support.attachments.download',
                ])

            </section>

            @can('support.tickets.reply')

                @if($ticket->status->canReply())

                    <form method="POST"
                          enctype="multipart/form-data"
                          action="{{ route('admin.support.reply', $ticket) }}"
                          class="space-y-4 rounded-2xl border bg-white p-5">

                        @csrf

                        <h3 class="font-bold">Respond to Customer</h3>

                        <textarea name="message"
                                  rows="5"
                                  required
                                  maxlength="5000"
                                  class="w-full rounded-xl border-slate-300">{{ old('message') }}</textarea>

                        <input type="file"
                               name="attachments[]"
                               multiple
                               accept="image/jpeg,image/png">

                        <label class="block text-sm font-semibold">
                            Ticket Status
                        </label>

                        <select name="status"
                                class="w-full rounded-xl border-slate-300">

                            <option value="">Keep current status</option>

                            @foreach([
                                \App\Enums\SupportTicketStatus::InProgress,
                                \App\Enums\SupportTicketStatus::AwaitingCustomer,
                                \App\Enums\SupportTicketStatus::Resolved,
                            ] as $status)

                                @if(
                                    $status === $ticket->status
                                    || $ticket->status->canTransitionTo($status)
                                )

                                    @if(
                                        $status !== \App\Enums\SupportTicketStatus::Resolved
                                        || auth()->user()->can('support.tickets.resolve')
                                    )

                                        <option value="{{ $status->value }}">
                                            {{ $status->label() }}
                                        </option>

                                    @endif

                                @endif

                            @endforeach

                        </select>

                        <button class="rounded-xl bg-emerald-700
                                       px-5 py-3 text-sm text-white">

                            Send Response

                        </button>

                    </form>

                @endif

            @endcan

        </div>

        <aside class="space-y-5">

            <section class="rounded-2xl border bg-white p-5">

                <h3 class="font-bold">Customer Information</h3>

                <p class="mt-3 text-sm font-semibold">
                    {{ $ticket->customer->name }}
                </p>

                <p class="mt-1 break-all text-sm text-slate-500">
                    {{ $ticket->customer->email }}
                </p>

                <div class="mt-4 space-y-2 text-sm">

                    <p>Category: {{ $ticket->category_label }}</p>

                    <p>Priority: {{ ucfirst($ticket->priority) }}</p>

                    <p>
                        Assigned to:
                        {{ $ticket->assignedOfficer?->name ?? 'Unassigned' }}
                    </p>

                    @if($ticket->payment_id)
                        <p>Payment ID: {{ $ticket->payment_id }}</p>
                    @endif

                    @if($ticket->savings_challenge_id)
                        <p>Challenge ID: {{ $ticket->savings_challenge_id }}</p>
                    @endif

                </div>

            </section>

            @if($ticket->status->canReply())

                @can('support.tickets.assign')

                    <form method="POST"
                          action="{{ route('admin.support.assign', $ticket) }}"
                          class="space-y-3 rounded-2xl border bg-white p-5">

                        @csrf
                        @method('PATCH')

                        <h3 class="font-bold">Assign Ticket</h3>

                        <select name="assigned_to"
                                required
                                class="w-full rounded-xl border-slate-300">

                            <option value="">Select officer</option>

                            @foreach($officers as $officer)

                                <option value="{{ $officer->id }}"
                                    @selected(
                                        (int) $ticket->assigned_to
                                        === (int) $officer->id
                                    )>

                                    {{ $officer->name }}

                                </option>

                            @endforeach

                        </select>

                        <button class="rounded-xl border px-4 py-2 text-sm">
                            Assign Officer
                        </button>

                    </form>

                @endcan

                @can('support.tickets.prioritize')

                    <form method="POST"
                          action="{{ route('admin.support.prioritize', $ticket) }}"
                          class="space-y-3 rounded-2xl border bg-white p-5">

                        @csrf
                        @method('PATCH')

                        <h3 class="font-bold">Ticket Priority</h3>

                        <select name="priority"
                                class="w-full rounded-xl border-slate-300">

                            @foreach(config('support.priorities') as $key => $label)

                                <option value="{{ $key }}"
                                    @selected($ticket->priority === $key)>

                                    {{ $label }}

                                </option>

                            @endforeach

                        </select>

                        <button class="rounded-xl border px-4 py-2 text-sm">
                            Update Priority
                        </button>

                    </form>

                @endcan

            @endif

            <div class="rounded-xl bg-amber-50 p-4 text-xs text-amber-800">

                Financial complaints must be referred to the
                appropriate verification or finance team.
                Support responses do not authorize financial adjustments.

            </div>

        </aside>

    </div>

</div>

@endsection
