
@extends('layouts.customer')

@section('title', 'Documents & Agreements')
@section('page_heading', 'Documents & Agreements')

@section('dashboard-content')

<div class="mx-auto max-w-6xl space-y-6">

    <a href="{{ route('customer.account.index') }}"
       class="text-sm font-semibold text-emerald-700">

        &larr; My Account

    </a>

    <section class="rounded-2xl border bg-white p-6">

        <h2 class="text-xl font-bold">
            Documents & Agreements
        </h2>

        <p class="mt-2 text-sm leading-6 text-slate-500">

            Access your official savings agreements,
            contribution receipts and financial statements
            in one secure location.

        </p>

    </section>

    <div class="grid grid-cols-3 gap-3">

        @foreach([
            'agreements' => 'Savings Agreements',
            'receipts' => 'Payment Receipts',
            'statements' => 'Savings Statements',
        ] as $key => $label)

            <a href="{{ route(
                    'customer.documents.index',
                    ['type' => $key]
                ) }}"
               class="rounded-2xl border bg-white p-4
                      sm:p-5
                      {{ $type === $key
                          ? 'border-emerald-500 ring-1 ring-emerald-500'
                          : 'border-slate-200' }}">

                <p class="text-xs font-medium
                          text-slate-500">

                    {{ $label }}

                </p>

                <p class="mt-3 text-2xl font-bold
                          text-emerald-700">

                    {{ number_format($summary[$key]) }}

                </p>

            </a>

        @endforeach

    </div>

    <form method="GET"
          action="{{ route('customer.documents.index') }}"
          class="flex flex-wrap gap-3 rounded-2xl
                 border bg-white p-4">

        <input type="hidden"
               name="type"
               value="{{ $type }}">

        <input type="search"
               name="search"
               value="{{ $search }}"
               maxlength="100"
               placeholder="Search documents..."
               class="min-w-0 flex-1 rounded-xl
                      border-slate-300">

        <button class="rounded-xl bg-slate-900
                       px-5 py-2 text-sm
                       font-semibold text-white">

            Search

        </button>

        @if($search !== '')

            <a href="{{ route(
                    'customer.documents.index',
                    ['type' => $type]
                ) }}"
               class="rounded-xl border px-4 py-2
                      text-sm font-semibold">

                Clear

            </a>

        @endif

    </form>

    <div class="grid gap-4 md:grid-cols-2">

        @forelse($documents as $document)

            <article class="space-y-4 rounded-2xl
                            border bg-white p-5">

                @if($type === 'agreements')

                    <div class="flex items-start
                                justify-between gap-3">

                        <div>

                            <h3 class="font-bold">

                                {{ $document->agreement->title }}

                            </h3>

                            <p class="mt-1 text-sm
                                      text-slate-500">

                                {{ $document->challenge->name }}

                            </p>

                        </div>

                        <span class="rounded-full
                                     bg-emerald-50 px-3 py-1
                                     text-xs font-semibold
                                     text-emerald-700">

                            Accepted

                        </span>

                    </div>

                    <div class="space-y-1 text-xs
                                text-slate-500">

                        <p>

                            Reference:
                            {{ $document->challenge->challenge_code }}

                        </p>

                        <p>

                            Agreement Version:
                            {{ $document->agreement->version }}

                        </p>

                        <p>

                            Accepted:
                            {{ $document->accepted_at
                                ->format('d M Y, H:i') }}

                        </p>

                    </div>

                    <div class="flex flex-wrap gap-3
                                border-t pt-4">

                        <a href="{{ route(
                                'customer.documents.agreements.show',
                                $document
                            ) }}"
                           class="rounded-xl border
                                  px-4 py-2 text-sm
                                  font-semibold">

                            View Agreement

                        </a>

                        <a href="{{ route(
                                'customer.documents.agreements.download',
                                $document
                            ) }}"
                           class="rounded-xl bg-emerald-600
                                  px-4 py-2 text-sm
                                  font-semibold text-white">

                            Download PDF

                        </a>

                    </div>

                @elseif($type === 'receipts')

                    <div class="flex items-start
                                justify-between gap-3">

                        <div>

                            <h3 class="font-bold">
                                Savings Contribution Receipt
                            </h3>

                            <p class="mt-1 text-sm
                                      text-slate-500">

                                {{ $document->payment
                                    ->challenge->name }}

                            </p>

                        </div>

                        <span class="rounded-full
                                     bg-emerald-50 px-3 py-1
                                     text-xs font-semibold
                                     text-emerald-700">

                            Issued

                        </span>

                    </div>

                    <p class="text-2xl font-bold
                              text-emerald-700">

                        {{ $document->payment->currency }}

                        {{ number_format(
                            $document->payment->amount,
                            2
                        ) }}

                    </p>

                    <div class="space-y-1 text-xs
                                text-slate-500">

                        <p>

                            Receipt:
                            {{ $document->receipt_number }}

                        </p>

                        <p>

                            Issued:
                            {{ $document->issued_at
                                ->format('d M Y, H:i') }}

                        </p>

                    </div>

                    <div class="flex flex-wrap gap-3
                                border-t pt-4">

                        <a href="{{ route(
                                'customer.receipts.show',
                                $document
                            ) }}"
                           class="rounded-xl border
                                  px-4 py-2 text-sm
                                  font-semibold">

                            View Receipt

                        </a>

                        <a href="{{ route(
                                'customer.receipts.download',
                                $document
                            ) }}"
                           class="rounded-xl bg-emerald-600
                                  px-4 py-2 text-sm
                                  font-semibold text-white">

                            Download PDF

                        </a>

                    </div>

                @else

                    <div>

                        <h3 class="font-bold">

                            {{ $document->name }}

                        </h3>

                        <p class="mt-1 text-sm
                                  text-slate-500">

                            {{ $document->product?->name
                                ?? 'Savings Challenge' }}

                        </p>

                    </div>

                    <div class="space-y-1 text-xs
                                text-slate-500">

                        <p>

                            Reference:
                            {{ $document->challenge_code }}

                        </p>

                        <p>

                            Status:
                            {{ ucfirst(str_replace(
                                '_',
                                ' ',
                                $document->status->value
                            )) }}

                        </p>

                        <p>

                            Start Date:
                            {{ $document->start_date
                                ?->format('d M Y') }}

                        </p>

                    </div>

                    <form method="GET"
                          action="{{ route(
                              'customer.statements.show',
                              $document
                          ) }}"
                          class="space-y-3 border-t pt-4">

                        <div class="grid grid-cols-2 gap-3">

                            <div>

                                <label class="mb-1 block
                                              text-xs
                                              font-semibold">

                                    From

                                </label>

                                <input type="date"
                                       name="from"
                                       value="{{ now('Africa/Accra')
                                           ->startOfMonth()
                                           ->toDateString() }}"
                                       max="{{ now('Africa/Accra')
                                           ->toDateString() }}"
                                       required
                                       class="w-full rounded-xl
                                              border-slate-300
                                              text-sm">

                            </div>

                            <div>

                                <label class="mb-1 block
                                              text-xs
                                              font-semibold">

                                    To

                                </label>

                                <input type="date"
                                       name="to"
                                       value="{{ now('Africa/Accra')
                                           ->toDateString() }}"
                                       max="{{ now('Africa/Accra')
                                           ->toDateString() }}"
                                       required
                                       class="w-full rounded-xl
                                              border-slate-300
                                              text-sm">

                            </div>

                        </div>

                        <button class="w-full rounded-xl
                                       bg-emerald-600 px-4 py-3
                                       text-sm font-semibold
                                       text-white">

                            Generate Statement

                        </button>

                    </form>

                @endif

            </article>

        @empty

            <div class="rounded-2xl border bg-white
                        p-10 text-center md:col-span-2">

                <h3 class="font-bold">
                    No Documents Found
                </h3>

                <p class="mt-2 text-sm text-slate-500">

                    @if($search !== '')

                        No documents match your search.

                    @elseif($type === 'agreements')

                        Your accepted savings agreements
                        will appear here.

                    @elseif($type === 'receipts')

                        Receipts will appear here after
                        your contributions have been verified.

                    @else

                        Your savings challenges will appear
                        here when you enroll in a product.

                    @endif

                </p>

            </div>

        @endforelse

    </div>

    {{ $documents->links() }}

    <section class="rounded-2xl border bg-slate-50 p-5">

        <h3 class="text-sm font-semibold">
            Document Security
        </h3>

        <p class="mt-2 text-xs leading-6 text-slate-500">

            Your documents contain confidential information.
            Only share them with trusted recipients.
            EasySaveGH will never request your password,
            Mobile Money PIN or banking credentials
            to verify a document.

        </p>

    </section>

</div>

@endsection
