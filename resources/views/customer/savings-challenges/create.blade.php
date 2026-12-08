
@extends('layouts.customer')

@section('title', 'Plan Your Savings')
@section('page_heading', 'Plan Your Savings')

@section('dashboard-content')

<div class="mx-auto max-w-6xl space-y-6">

    <a href="{{ route('customer.savings-products.index') }}"
       class="text-sm font-semibold text-emerald-700">

        &larr; Explore Savings Products

    </a>


    {{-- Product Overview --}}

    <section class="rounded-2xl bg-emerald-800
                    p-6 text-white sm:p-8">

        <p class="text-xs font-semibold uppercase
                  tracking-widest text-emerald-200">

            {{ $product->discovery_category }}

        </p>

        <h2 class="mt-3 text-3xl font-bold">

            {{ $product->name }}

        </h2>

        <p class="mt-3 max-w-2xl text-sm
                  leading-6 text-emerald-100">

            {{ $product->customer_description }}

        </p>

        <div class="mt-6 grid grid-cols-2 gap-4
                    border-t border-emerald-600
                    pt-5 sm:grid-cols-4">

            <div>

                <p class="text-xs text-emerald-200">
                    Frequency
                </p>

                <p class="mt-1 font-bold capitalize">

                    {{ $product->frequency }}

                </p>

            </div>

            <div>

                <p class="text-xs text-emerald-200">
                    Contributions
                </p>

                <p class="mt-1 font-bold">

                    {{ $product->periods }}

                </p>

            </div>

            <div>

                <p class="text-xs text-emerald-200">
                    Model
                </p>

                <p class="mt-1 font-bold capitalize">

                    {{ $product->amount_rule }}

                </p>

            </div>

            <div>

                <p class="text-xs text-emerald-200">
                    Start Rule
                </p>

                <p class="mt-1 font-bold">

                    {{ $product->start_label }}

                </p>

            </div>

        </div>

    </section>


    @if($errors->any())

        <div role="alert"
             class="rounded-xl border border-red-200
                    bg-red-50 p-4 text-sm text-red-700">

            <ul class="list-disc space-y-1 pl-5">

                @foreach($errors->all() as $error)

                    <li>{{ $error }}</li>

                @endforeach

            </ul>

        </div>

    @endif


    <form method="POST"
          action="{{ route(
              'customer.savings.preview',
              $product
          ) }}"
          x-data="{
              amount: @js(old(
                  'amount',
                  $product->minimum_amount
              )),
              periods: @js($product->periods),
              rule: @js($product->amount_rule),
              minimum: @js($product->minimum_amount),
              maximum: @js($product->maximum_amount),

              get basePesewas() {
                  const value = String(this.amount);

                  if (!/^\d{1,13}(\.\d{1,2})?$/.test(value)) {
                      return 0;
                  }

                  return Math.round(Number(value) * 100);
              },

              get multiplier() {
                  return this.rule === 'incremental'
                      ? this.periods * (this.periods + 1) / 2
                      : this.periods;
              },

              get totalPesewas() {
                  return this.basePesewas * this.multiplier;
              },

              get lastPesewas() {
                  return this.basePesewas * (
                      this.rule === 'incremental'
                          ? this.periods
                          : 1
                  );
              },

              get validAmount() {
                  return this.basePesewas > 0
                      && Number(this.amount) >= Number(this.minimum)
                      && (
                          this.maximum === null
                          || Number(this.amount) <= Number(this.maximum)
                      )
                      && Number.isSafeInteger(this.totalPesewas)
                      && this.totalPesewas <= 999999999999999;
              },

              money(pesewas) {
                  return 'GHS ' + (pesewas / 100)
                      .toLocaleString('en-GH', {
                          minimumFractionDigits: 2,
                          maximumFractionDigits: 2
                      });
              }
          }"
          class="grid items-start gap-6 lg:grid-cols-5">

        @csrf


        {{-- Plan Configuration --}}

        <section class="space-y-6 rounded-2xl
                        border bg-white p-6 lg:col-span-3">

            <div>

                <h3 class="text-lg font-bold">

                    Personalize Your Savings Plan

                </h3>

                <p class="mt-1 text-sm text-slate-500">

                    Choose an amount that you can
                    comfortably maintain.

                </p>

            </div>


            <div>

                <label for="name"
                       class="mb-2 block text-sm font-semibold">

                    Savings Goal Name (Optional)

                </label>

                <input id="name"
                       type="text"
                       name="name"
                       maxlength="150"
                       value="{{ old('name') }}"
                       placeholder="e.g. My Business Capital"
                       class="w-full rounded-xl
                              border-slate-300 p-3">

                <p class="mt-2 text-xs text-slate-500">

                    Give your challenge a personal
                    name to help you stay motivated.

                </p>

            </div>


            <div>

                <label for="amount"
                       class="mb-2 block text-sm font-semibold">

                    {{ $product->amount_rule === 'incremental'
                        ? 'Starting Contribution (GHS)'
                        : 'Contribution Per Period (GHS)' }}

                </label>

                <input id="amount"
                       name="amount"
                       type="number"
                       inputmode="decimal"
                       min="{{ $product->minimum_amount }}"
                       @if($product->maximum_amount !== null)
                           max="{{ $product->maximum_amount }}"
                       @endif
                       step="0.01"
                       x-model="amount"
                       value="{{ old(
                           'amount',
                           $product->minimum_amount
                       ) }}"
                       required
                       class="w-full rounded-xl
                              border-slate-300 p-4
                              text-xl font-bold">

                <div class="mt-3 flex flex-wrap gap-2">

                    @foreach([5, 10, 20, 50, 100, 200] as $preset)

                        @if(
                            $preset >= $product->minimum_amount
                            && (
                                $product->maximum_amount === null
                                || $preset <= $product->maximum_amount
                            )
                        )

                            <button type="button"
                                    @click="amount = '{{ $preset }}'"
                                    :class="Number(amount) === {{ $preset }}
                                        ? 'border-emerald-600 bg-emerald-50 text-emerald-700'
                                        : 'border-slate-200'"
                                    class="rounded-lg border
                                           px-4 py-2 text-sm
                                           font-semibold">

                                GHS {{ $preset }}

                            </button>

                        @endif

                    @endforeach

                </div>

                <p class="mt-3 text-xs text-slate-500">

                    Minimum:
                    GHS {{ number_format(
                        $product->minimum_amount, 2
                    ) }}

                    @if($product->maximum_amount !== null)

                        · Maximum:
                        GHS {{ number_format(
                            $product->maximum_amount, 2
                        ) }}

                    @endif

                </p>

            </div>


            <div>

                <label for="start_date"
                       class="mb-2 block text-sm font-semibold">

                    Preferred Start Date

                </label>

                <input id="start_date"
                       type="date"
                       name="start_date"
                       min="{{ now('Africa/Accra')->toDateString() }}"
                       value="{{ old(
                           'start_date',
                           $defaultStartDate
                       ) }}"
                       required
                       class="w-full rounded-xl
                              border-slate-300 p-3">

                <p class="mt-2 text-xs text-slate-500">

                    @if($product->start_rule === 'calendar_year')

                        This challenge must start on January 1.

                    @elseif($product->start_rule === 'calendar_month')

                        This challenge must start on the
                        first day of an eligible month.

                    @else

                        Choose today or a future date.

                    @endif

                </p>

            </div>


            <div class="rounded-xl bg-blue-50
                        p-4 text-sm text-blue-800">

                <p class="font-semibold">

                    What Happens Next?

                </p>

                <p class="mt-2 leading-6">

                    We will generate your complete contribution
                    schedule and present the savings agreement
                    for your review. No money will be collected
                    at this stage.

                </p>

            </div>

            <button type="submit"
                    :disabled="!validAmount"
                    class="w-full rounded-xl bg-emerald-600
                           px-5 py-4 font-semibold text-white
                           hover:bg-emerald-700
                           disabled:cursor-not-allowed
                           disabled:opacity-50">

                Preview My Savings Plan

            </button>

        </section>


        {{-- Live Savings Calculator --}}

        <aside class="space-y-4 lg:sticky lg:top-6
                      lg:col-span-2">

            <section class="rounded-2xl border bg-white p-5">

                <h3 class="font-bold">

                    Your Savings Estimate

                </h3>

                <div class="mt-4 rounded-xl
                            bg-emerald-800 p-5 text-white">

                    <p class="text-xs text-emerald-200">

                        Estimated Total Savings

                    </p>

                    <p class="mt-2 break-all text-3xl font-bold"
                       x-text="validAmount
                           ? money(totalPesewas)
                           : '—'">

                    </p>

                    <p class="mt-2 text-xs text-emerald-200">

                        {{ $product->periods }}
                        {{ $product->frequency }} contributions

                    </p>

                </div>

                <div class="mt-5 space-y-4 text-sm">

                    <div class="flex justify-between gap-3">

                        <span class="text-slate-500">
                            First Contribution
                        </span>

                        <strong x-text="validAmount
                            ? money(basePesewas)
                            : '—'">
                        </strong>

                    </div>

                    <div class="flex justify-between gap-3">

                        <span class="text-slate-500">
                            Final Contribution
                        </span>

                        <strong x-text="validAmount
                            ? money(lastPesewas)
                            : '—'">
                        </strong>

                    </div>

                    <div class="flex justify-between gap-3">

                        <span class="text-slate-500">
                            Average Contribution
                        </span>

                        <strong x-text="validAmount
                            ? money(Math.round(
                                totalPesewas / periods
                            ))
                            : '—'">
                        </strong>

                    </div>

                </div>

                <p class="mt-5 border-t pt-4
                          text-xs leading-5 text-slate-500">

                    This is an estimate of your gross
                    contributions. The official schedule
                    will be generated on the next page.

                </p>

            </section>


            @if($product->amount_rule === 'incremental')

                <div class="rounded-xl border border-amber-200
                            bg-amber-50 p-4 text-sm
                            text-amber-800">

                    <p class="font-semibold">

                        Increasing Contributions

                    </p>

                    <p class="mt-2 leading-6">

                        Your contribution increases by your
                        starting amount every period.
                        Make sure you can afford the later
                        installments before enrolling.

                    </p>

                </div>

            @endif

        </aside>

    </form>

</div>

@endsection
