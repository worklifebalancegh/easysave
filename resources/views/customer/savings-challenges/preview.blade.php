@extends('layouts.customer')

@section('title', 'Review Savings Agreement')
@section('page_heading', 'Review Your Savings Plan')

@section('dashboard-content')

<div class="mx-auto max-w-5xl space-y-6">

    <div>
        <h2 class="text-2xl font-bold text-gray-900">
            Review Your Savings Challenge
        </h2>

        <p class="mt-2 text-sm text-gray-500">
            Review the schedule and agreement carefully before confirming.
        </p>
    </div>

    @php
        $firstSchedule = $schedule['schedules'][0];
        $lastSchedule = $schedule['schedules'][
            count($schedule['schedules']) - 1
        ];
    @endphp

    <div class="rounded-2xl bg-emerald-800 p-6 text-white">
        <p class="text-sm text-emerald-200">
            {{ $product->name }}
        </p>

        <p class="mt-2 text-3xl font-bold">
            GHS {{ number_format(
                $schedule['target_amount'], 2
            ) }}
        </p>

        <p class="mt-1 text-xs text-emerald-200">
            Gross Savings Target
        </p>
    </div>

    <div class="grid grid-cols-2 gap-4 sm:grid-cols-3">
        @foreach([
            [
                'label' => 'First Contribution',
                'value' => 'GHS ' . number_format(
                    $firstSchedule['expected_amount'], 2
                ),
            ],
            [
                'label' => 'Final Contribution',
                'value' => 'GHS ' . number_format(
                    $lastSchedule['expected_amount'], 2
                ),
            ],
            [
                'label' => 'Total Contributions',
                'value' => count($schedule['schedules']),
            ],
            [
                'label' => 'Start Date',
                'value' => \Carbon\Carbon::parse(
                    $schedule['start_date']
                )->format('d M Y'),
            ],
            [
                'label' => 'Final Contribution Date',
                'value' => \Carbon\Carbon::parse(
                    $schedule['end_date']
                )->format('d M Y'),
            ],
            [
                'label' => 'Contribution Model',
                'value' => ucfirst($product->amount_rule),
            ],
        ] as $item)
            <div class="rounded-2xl border bg-white p-5">
                <p class="text-xs text-slate-500">
                    {{ $item['label'] }}
                </p>

                <p class="mt-2 text-lg font-bold">
                    {{ $item['value'] }}
                </p>
            </div>
        @endforeach
    </div>

    <section class="overflow-hidden rounded-2xl border bg-white">

        <div class="border-b p-6">
            <h3 class="text-lg font-bold">Contribution Schedule</h3>
        </div>

        <div class="max-h-96 overflow-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="sticky top-0 bg-gray-50">
                    <tr>
                        <th class="px-5 py-3">Period</th>
                        <th class="px-5 py-3">Due Date</th>
                        <th class="px-5 py-3">Contribution</th>
                    </tr>
                </thead>

                <tbody class="divide-y">
                    @foreach($schedule['schedules'] as $row)
                        <tr>
                            <td class="px-5 py-3">
                                {{ $row['period_number'] }}
                            </td>

                            <td class="px-5 py-3">
                                {{ $row['due_date'] }}
                            </td>

                            <td class="px-5 py-3 font-semibold">
                                GHS {{ number_format($row['expected_amount'], 2) }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>

            </table>
        </div>

    </section>

    <section class="rounded-2xl border bg-white p-6">

        <h3 class="text-lg font-bold">
            {{ $agreement->title }}
        </h3>

        <p class="mt-1 text-xs text-gray-500">
            Agreement version {{ $agreement->version }}
        </p>

        <div class="mt-5 max-h-80 overflow-y-auto rounded-xl bg-gray-50 p-5 text-sm leading-7 whitespace-pre-wrap text-gray-700">{{ $agreement->content }}</div>

    </section>


    <form method="POST"
          action="{{ route(
              'customer.savings.confirm',
              $product
          ) }}"
          x-data="{
              accepted: false,
              submitting: false
          }"
          @submit="submitting = true"
          class="space-y-5 rounded-2xl
                 border bg-white p-6">

        @csrf

        <input type="hidden"
               name="preview_token"
               value="{{ $token }}">


        <div class="rounded-xl bg-blue-50
                    p-4 text-sm text-blue-800">

            <p class="font-semibold">

                Before You Confirm

            </p>

            <p class="mt-2 leading-6">

                Your savings enrollment will be reviewed
                by our team. Once approved, you will be
                able to make your first contribution.

                Your challenge will only become active
                after your first payment has been
                verified and approved.

            </p>

        </div>


        <label class="flex items-start gap-3 text-sm">

            <input type="checkbox"
                   name="accept_terms"
                   value="1"
                   x-model="accepted"
                   required
                   class="mt-1 rounded text-emerald-600">

            <span class="leading-6">

                I confirm that I have reviewed the
                complete contribution schedule and
                the savings product agreement.

                I understand my contribution obligations
                and accept the applicable product terms.

            </span>

        </label>


        <div class="flex flex-col gap-3 sm:flex-row">

            <a href="{{ route(
                    'customer.savings.create',
                    $product
                ) }}"
               class="rounded-xl border px-5 py-3
                      text-center text-sm font-semibold">

                Modify Savings Plan

            </a>

            <button type="submit"
                    :disabled="!accepted || submitting"
                    class="flex-1 rounded-xl bg-emerald-600
                           px-5 py-3 font-semibold text-white
                           hover:bg-emerald-700
                           disabled:cursor-not-allowed
                           disabled:opacity-50">

                <span x-show="!submitting">

                    Confirm Savings Enrollment

                </span>

                <span x-show="submitting" x-cloak>

                    Submitting Enrollment...

                </span>

            </button>

        </div>

        <p class="text-center text-xs text-slate-500">

            Your savings preview is valid for 30 minutes.
            No payment will be collected at this stage.

        </p>

    </form>


</div>

@endsection
