
@extends('layouts.customer')

@section('title', 'Communication Preferences')
@section('page_heading', 'Communication Preferences')

@section('dashboard-content')

<div class="mx-auto max-w-4xl space-y-6">

    <a href="{{ route('customer.account.index') }}"
       class="text-sm font-semibold text-emerald-700">

        &larr; My Account

    </a>

    @if(session('success'))

        <div class="rounded-xl border border-emerald-200
                    bg-emerald-50 p-4 text-sm
                    text-emerald-800">

            {{ session('success') }}

        </div>

    @endif

    @if($errors->any())

        <div class="rounded-xl border border-red-200
                    bg-red-50 p-4 text-sm text-red-700">

            @foreach($errors->all() as $error)

                <p>{{ $error }}</p>

            @endforeach

        </div>

    @endif

    <section class="rounded-2xl bg-emerald-800
                    p-6 text-white">

        <h2 class="text-xl font-bold">
            Stay Connected with EasySaveGH
        </h2>

        <p class="mt-2 text-sm leading-6
                  text-emerald-100">

            Choose your optional communication preferences. Automated savings reminders and progress updates in this phase are delivered to your in-app inbox only.

        </p>

    </section>

    <section class="rounded-2xl border
                    bg-slate-50 p-5">

        <h3 class="font-bold">
            Essential Account Notifications
        </h3>

        <p class="mt-2 text-sm leading-6
                  text-slate-600">

            Important security alerts, identity
            verification updates, transaction
            confirmations and service notices
            are managed separately from your
            optional communication preferences.

        </p>

    </section>

    <p class="rounded-xl border bg-white p-4 text-sm text-slate-600">
        Marketing and education preferences are saved for future use. Only optional in-app savings reminders and progress updates are automated here.
        @unless(config('customer_notifications.enabled'))
            Automated savings delivery is currently disabled.
        @endunless
    </p>

    @if(!$settings['saved'])

        <div class="rounded-xl border border-amber-200
                    bg-amber-50 p-4 text-sm
                    text-amber-800">

            You have not saved your communication
            preferences yet. Review the suggested
            settings below and save your choices.

        </div>

    @endif

    @php

        $groups = [

            'savings_reminders' => [
                'title' => 'Savings Reminders',
                'description' =>
                    'Receive reminders about upcoming '
                    . 'and outstanding contributions.',
            ],

            'savings_progress' => [
                'title' => 'Savings Progress Updates',
                'description' =>
                    'Stay informed about your savings '
                    . 'progress and achievements.',
            ],

            'marketing' => [
                'title' => 'Products & Promotions',
                'description' =>
                    'Receive information about new products, '
                    . 'referral programmes and special offers.',
            ],

            'education' => [
                'title' => 'Financial Education',
                'description' =>
                    'Receive useful savings tips and '
                    . 'financial education content.',
            ],

        ];

    @endphp

    <form method="POST"
          action="{{ route('customer.communication.update') }}"
          class="space-y-6">

        @csrf
        @method('PATCH')

        <input type="hidden"
               name="version"
               value="{{ $settings['version'] }}">

        <input type="hidden"
               name="consent_version"
               value="{{ config(
                   'communication.consent_version'
               ) }}">

        @foreach(
            config('communication.defaults')
            as $category => $channels
        )

            <section class="rounded-2xl border
                            bg-white p-6">

                <h3 class="text-lg font-bold">

                    {{ $groups[$category]['title'] }}

                </h3>

                <p class="mt-2 text-sm text-slate-500">

                    {{ $groups[$category]['description'] }}

                </p>

                <div class="mt-5 divide-y">

                    @foreach($channels as $channel => $default)

                        @php

                            $field =
                                "preferences.$category.$channel";

                            $checked = (bool) old(
                                $field,
                                data_get(
                                    $settings['preferences'],
                                    "$category.$channel",
                                    false
                                )
                            );

                        @endphp

                        <div class="flex items-center
                                    justify-between
                                    gap-4 py-4">

                            <div class="flex-1">

                                <label for="{{ $category }}-{{ $channel }}"
                                       class="text-sm font-semibold">

                                    {{ config(
                                        "communication.channels.$channel.label"
                                    ) }}

                                </label>

                                @if(in_array(
                                    $channel,
                                    ['mail', 'sms', 'whatsapp']
                                ))

                                    <p class="mt-1 text-xs
                                              text-slate-500">

                                        @if($category === 'savings_reminders' && $channel === 'sms')
                                            Staff may manually send savings reminders, including outstanding amounts, to your privately controlled registered phone after confirming ownership. You can withdraw consent here at any time.
                                        @else
                                            Preference saved for future delivery. Automated delivery through this channel is not included in this phase.
                                        @endif

                                    </p>

                                @endif

                                @if(
                                    $channel === 'mail'
                                    && !$customer->hasVerifiedEmail()
                                )

                                    <p class="mt-1 text-xs
                                              text-amber-700">

                                        Email verification
                                        required for delivery.

                                    </p>

                                @endif

                            </div>

                            <input type="hidden"
                                   name="preferences[{{ $category }}][{{ $channel }}]"
                                   value="0">

                            <label class="relative inline-flex
                                          cursor-pointer
                                          items-center">

                                <input type="checkbox"
                                       id="{{ $category }}-{{ $channel }}"
                                       name="preferences[{{ $category }}][{{ $channel }}]"
                                       value="1"
                                       @checked($checked)
                                       class="peer sr-only">

                                <span class="h-6 w-11 rounded-full
                                             bg-slate-300
                                             transition-colors
                                             peer-checked:bg-emerald-600
                                             peer-focus-visible:ring-2
                                             peer-focus-visible:ring-emerald-500
                                             after:absolute
                                             after:left-0.5
                                             after:top-0.5
                                             after:h-5
                                             after:w-5
                                             after:rounded-full
                                             after:bg-white
                                             after:transition-transform
                                             peer-checked:after:translate-x-5">

                                </span>

                            </label>

                        </div>

                    @endforeach

                </div>

            </section>

        @endforeach

        {{-- REMINDER SCHEDULE --}}

        <section class="rounded-2xl border
                        bg-white p-6">

            <h3 class="text-lg font-bold">
                Reminder Schedule
            </h3>

            <p class="mt-2 text-sm text-slate-500">

                Choose when you would prefer to
                receive optional savings reminders.

            </p>

            <div class="mt-5 grid gap-5 sm:grid-cols-2">

                <div>

                    <label for="reminder_frequency"
                           class="mb-2 block text-sm
                                  font-semibold">

                        Reminder Frequency

                    </label>

                    <select id="reminder_frequency"
                            name="reminder_frequency"
                            class="w-full rounded-xl
                                   border-slate-300">

                        @foreach([
                            'due' => 'Daily when due or overdue',
                            'weekly' => 'Weekly summary (Monday)',
                            'monthly' => 'Monthly summary (first day)',
                        ] as $value => $label)

                            <option value="{{ $value }}"
                                @selected(
                                    old(
                                        'reminder_frequency',
                                        $settings['reminder_frequency']
                                    ) === $value
                                )>

                                {{ $label }}

                            </option>

                        @endforeach

                    </select>

                </div>

                <div>

                    <label for="reminder_time"
                           class="mb-2 block text-sm
                                  font-semibold">

                        Preferred Time (GMT)

                    </label>

                    <select id="reminder_time"
                            name="reminder_time"
                            class="w-full rounded-xl
                                   border-slate-300">

                        @foreach(
                            config(
                                'communication.reminders.allowed_times'
                            ) as $time
                        )

                            <option value="{{ $time }}"
                                @selected(
                                    old(
                                        'reminder_time',
                                        $settings['reminder_time']
                                    ) === $time
                                )>

                                {{ $time }}

                            </option>

                        @endforeach

                    </select>

                </div>

            </div>

            <p class="mt-4 text-xs text-slate-500">

                In-app reminders are generated on the selected day at or after your preferred time (GMT), once per day when outstanding instalments qualify. A scheduler must be enabled. Challenges with pending payment verification are excluded.

            </p>

        </section>

        {{-- CONSENT & SAVE --}}

        <section class="rounded-2xl border
                        bg-white p-6">

            <h3 class="font-bold">
                Your Communication Choices
            </h3>

            <p class="mt-3 text-sm leading-6
                      text-slate-600">

                {{ config('communication.consent_text') }}

            </p>

            <p class="mt-3 text-xs text-slate-500">

                Saving your choices records your
                selected permissions. You can turn
                off any optional communication
                at any time.

            </p>

            <div class="mt-5 flex flex-wrap gap-3">

                <button type="submit"
                        class="rounded-xl bg-emerald-600
                               px-6 py-3 text-sm
                               font-semibold text-white">

                    Save Communication Preferences

                </button>

                <a href="{{ route('customer.account.index') }}"
                   class="rounded-xl border px-6 py-3
                          text-sm font-semibold">

                    Cancel

                </a>

            </div>

        </section>

    </form>

    {{-- COMMUNICATION HISTORY --}}

    <section class="rounded-2xl border
                    bg-white p-6">

        <h3 class="text-lg font-bold">
            Preference History
        </h3>

        <p class="mt-2 text-sm text-slate-500">

            Review your previous communication
            preference changes.

        </p>

        <div class="mt-5 divide-y">

            @forelse($history as $event)

                <div class="space-y-3 py-4">

                    <div class="flex items-start
                                justify-between gap-3">

                        <div>

                            <p class="text-sm font-semibold">

                                {{ $event->previous_settings
                                    === null
                                    ? 'Initial preferences saved'
                                    : 'Preferences updated' }}

                            </p>

                            <p class="mt-1 text-xs
                                      text-slate-500">

                                Consent version:
                                {{ $event->consent_version }}

                            </p>

                        </div>

                        <p class="text-xs text-slate-500">

                            {{ $event->occurred_at
                                ->timezone('Africa/Accra')
                                ->format('d M Y, H:i') }}

                        </p>

                    </div>

                    <details class="rounded-xl
                                    bg-slate-50 p-3">

                        <summary class="cursor-pointer
                                        text-sm font-medium">

                            View recorded choices

                        </summary>

                        <div class="mt-3 space-y-2">

                            @foreach(
                                $event->new_settings['preferences']
                                as $category => $channels
                            )

                                @foreach(
                                    $channels as $channel => $allowed
                                )

                                    <div class="flex
                                                justify-between
                                                gap-3 text-xs">

                                        <span>

                                            {{ ucfirst(
                                                str_replace(
                                                    '_',
                                                    ' ',
                                                    $category
                                                )
                                            ) }}

                                            —

                                            {{ config(
                                                "communication.channels.$channel.label",
                                                $channel
                                            ) }}

                                        </span>

                                        <span class="{{ $allowed
                                            ? 'text-emerald-700'
                                            : 'text-slate-500' }}">

                                            {{ $allowed
                                                ? 'Allowed'
                                                : 'Not allowed' }}

                                        </span>

                                    </div>

                                @endforeach

                            @endforeach

                            <p class="border-t pt-2 text-xs">

                                Reminder frequency:
                                {{ $event->new_settings['reminder_frequency'] }}

                            </p>

                            <p class="text-xs">

                                Reminder time:
                                {{ $event->new_settings['reminder_time'] }}
                                GMT

                            </p>

                            <p class="mt-3 text-xs
                                      leading-5 text-slate-500">

                                {{ $event->consent_text }}

                            </p>

                        </div>

                    </details>

                </div>

            @empty

                <p class="py-4 text-sm text-slate-500">

                    No communication preference
                    history is available yet.

                </p>

            @endforelse

        </div>

        {{ $history->links() }}

    </section>

</div>

@endsection
