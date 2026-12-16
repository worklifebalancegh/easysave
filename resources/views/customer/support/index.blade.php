
@extends('layouts.customer')

@section('title', 'Help & Support')
@section('page_heading', 'Help & Support')

@section('dashboard-content')

<div class="mx-auto max-w-5xl space-y-6">

    <section class="rounded-2xl bg-emerald-800 p-6 text-white">

        <h2 class="text-2xl font-bold">
            How can we help you?
        </h2>

        <p class="mt-2 text-sm text-emerald-100">
            Get assistance with your EasySaveGH account,
            contributions and savings challenges.
        </p>

        <a href="{{ route('customer.support.create') }}"
           class="mt-5 inline-flex rounded-xl bg-white
                  px-5 py-3 text-sm font-bold text-emerald-800">

            Create Support Request

        </a>

    </section>

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">

        @foreach([
            'payment' => 'Payments',
            'kyc' => 'Verification',
            'savings' => 'Savings',
            'payout' => 'Payouts',
        ] as $category => $label)

            <a href="{{ route('customer.support.create', [
                'category' => $category
            ]) }}"
               class="rounded-2xl border bg-white p-5">

                <p class="font-bold">{{ $label }}</p>

                <p class="mt-1 text-xs text-slate-500">
                    Get assistance
                </p>

            </a>

        @endforeach

    </div>

    <section class="rounded-2xl border bg-white p-6">

        <h3 class="text-lg font-bold">
            My Support Tickets
        </h3>

        <form method="GET" class="mt-4 flex gap-2">

            <select name="status"
                    class="rounded-xl border-slate-300">

                <option value="">All tickets</option>

                @foreach(
                    \App\Enums\SupportTicketStatus::cases()
                    as $status
                )

                    <option value="{{ $status->value }}"
                        @selected(request('status') === $status->value)>

                        {{ $status->label() }}

                    </option>

                @endforeach

            </select>

            <button class="rounded-xl border px-4 text-sm">
                Filter
            </button>

        </form>

        <div class="mt-5 divide-y">

            @forelse($tickets as $ticket)

                <a href="{{ route('customer.support.show', $ticket) }}"
                   class="block py-5">

                    <div class="flex items-center justify-between gap-3">

                        <span class="text-xs text-slate-500">
                            {{ $ticket->ticket_number }}
                        </span>

                        <span class="rounded-full bg-slate-100
                                     px-3 py-1 text-xs font-medium">

                            {{ $ticket->status->label() }}

                        </span>

                    </div>

                    <p class="mt-2 font-semibold">
                        {{ $ticket->subject }}
                    </p>

                    <p class="mt-1 text-xs text-slate-500">

                        {{ $ticket->category_label }}

                        ·

                        {{ $ticket->last_message_at
                            ->timezone('Africa/Accra')
                            ->format('d M Y, H:i') }}

                    </p>

                </a>

            @empty

                <p class="py-6 text-sm text-slate-500">
                    You have no support tickets matching this filter.
                </p>

            @endforelse

        </div>

        {{ $tickets->links() }}

    </section>

    <section class="rounded-2xl border bg-white p-6">

        <h3 class="text-lg font-bold">
            Frequently Asked Questions
        </h3>

        <div class="mt-4 divide-y">

            @foreach([
                'Why is my payment pending?' =>
                    'Payments remain pending until verification '
                    . 'and reconciliation are completed.',

                'Where can I find my receipts?' =>
                    'Open your payment history to access '
                    . 'available receipts for approved payments.',

                'Can I change my savings information?' =>
                    'Contact support for assistance. Changes '
                    . 'are subject to your savings agreement.',

                'When will I receive my savings?' =>
                    'Payouts depend on your savings agreement, '
                    . 'maturity conditions and verification.',
            ] as $question => $answer)

                <details class="py-4">

                    <summary class="cursor-pointer text-sm font-semibold">
                        {{ $question }}
                    </summary>

                    <p class="mt-3 text-sm leading-6 text-slate-600">
                        {{ $answer }}
                    </p>

                </details>

            @endforeach

        </div>

    </section>

    <section class="rounded-2xl border bg-white p-6">

        <h3 class="font-bold">Contact EasySaveGH</h3>

        @if(config('support.contact.email'))

            <a class="mt-3 block text-sm text-emerald-700"
               href="mailto:{{ config('support.contact.email') }}">

                {{ config('support.contact.email') }}

            </a>

        @endif

        @if(config('support.contact.phone'))

            <a class="mt-3 block text-sm text-emerald-700"
               href="tel:{{ config('support.contact.phone') }}">

                {{ config('support.contact.phone') }}

            </a>

        @endif

        @if(config('support.contact.whatsapp'))

            <a href="https://wa.me/{{ config('support.contact.whatsapp') }}"
               target="_blank"
               rel="noopener noreferrer"
               class="mt-3 block text-sm font-semibold text-emerald-700">

                Chat with us on WhatsApp

            </a>

        @endif

        <p class="mt-4 text-xs text-slate-500">

            Never share your password, Mobile Money PIN
            or verification codes with anyone.

        </p>

    </section>

</div>

@endsection
