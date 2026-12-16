
@extends('layouts.customer')

@section('title', 'Support Ticket')
@section('page_heading', 'Support Ticket')

@section('dashboard-content')

<div class="mx-auto max-w-4xl space-y-6">

    <a href="{{ route('customer.support.index') }}"
       class="text-sm font-semibold text-emerald-700">
        &larr; My Support Tickets
    </a>

    @if(session('success'))
        <div class="rounded-xl bg-emerald-50 p-4 text-emerald-800">
            {{ session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div class="rounded-xl bg-red-50 p-4 text-sm text-red-700">
            @foreach($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    <section class="rounded-2xl border bg-white p-6">

        <div class="flex flex-wrap items-center justify-between gap-3">

            <p class="text-xs text-slate-500">
                {{ $ticket->ticket_number }}
            </p>

            <span class="rounded-full bg-emerald-50
                         px-3 py-1 text-xs text-emerald-800">

                {{ $ticket->status->label() }}

            </span>

        </div>

        <h2 class="mt-3 text-xl font-bold">
            {{ $ticket->subject }}
        </h2>

        <p class="mt-2 text-sm text-slate-500">
            {{ $ticket->category_label }}
        </p>

    </section>

    <section class="rounded-2xl border bg-white p-5">

        @include('support.partials.conversation', [
            'attachmentRoute' => 'customer.support.attachments.download',
        ])

    </section>

    @if($ticket->status->canReply())

        <form method="POST"
              enctype="multipart/form-data"
              action="{{ route('customer.support.reply', $ticket) }}"
              class="space-y-4 rounded-2xl border bg-white p-5">

            @csrf

            <label for="message" class="block font-bold">
                Write a reply
            </label>

            <textarea id="message"
                      name="message"
                      rows="4"
                      required
                      maxlength="5000"
                      class="w-full rounded-xl border-slate-300">{{ old('message') }}</textarea>

            <input type="file"
                   name="attachments[]"
                   multiple
                   accept="image/jpeg,image/png">

            <p class="text-xs text-slate-500">
                Up to 3 images, 5 MB each.
            </p>

            <button class="rounded-xl bg-emerald-600
                           px-5 py-3 text-sm font-semibold text-white">

                Send Reply

            </button>

        </form>

    @endif

    @if($ticket->status === \App\Enums\SupportTicketStatus::Resolved)

        <section class="rounded-2xl border bg-emerald-50 p-5">

            <h3 class="font-bold">Has your issue been resolved?</h3>

            <p class="mt-2 text-sm text-slate-600">
                If you still need assistance, send another reply.
                Otherwise, you can close this ticket.
            </p>

            <form method="POST"
                  action="{{ route('customer.support.close', $ticket) }}"
                  class="mt-4">

                @csrf
                @method('PATCH')

                <button class="rounded-xl bg-emerald-700
                               px-5 py-3 text-sm text-white">

                    Accept Resolution & Close Ticket

                </button>

            </form>

        </section>

    @endif

    @if($ticket->status === \App\Enums\SupportTicketStatus::Closed)

        <div class="rounded-xl bg-slate-100 p-5 text-sm">

            This ticket has been closed.

            <a href="{{ route('customer.support.create') }}"
               class="font-semibold text-emerald-700">

                Create a new request

            </a>

        </div>

    @endif

</div>

@endsection
