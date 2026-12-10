
@extends('layouts.customer')

@section('title', 'Account Security')
@section('page_heading', 'Account Security')

@section('dashboard-content')

<div class="mx-auto max-w-5xl space-y-6">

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

    <section class="rounded-2xl bg-emerald-800
                    p-6 text-white">

        <h2 class="text-xl font-bold">
            Protect Your EasySaveGH Account
        </h2>

        <p class="mt-2 text-sm leading-6
                  text-emerald-100">

            Manage your password, login devices and
            two-factor authentication settings.

        </p>

        <div class="mt-5 rounded-xl bg-white/10 p-4">

            <p class="text-xs text-emerald-100">
                Two-Factor Authentication
            </p>

            <p class="mt-1 text-lg font-semibold">

                @if($customer->hasConfirmedTwoFactorAuthentication())

                    Enabled

                @elseif($customer->two_factor_secret)

                    Awaiting Confirmation

                @else

                    Not Enabled

                @endif

            </p>

        </div>

    </section>

    {{-- PASSWORD MANAGEMENT --}}

    <section class="rounded-2xl border bg-white p-6">

        <h3 class="text-lg font-bold">
            Change Password
        </h3>

        <p class="mt-2 text-sm text-slate-500">

            Use a strong password that you do not
            use on other websites.

        </p>

        @if(session('status') === 'password-updated')

            <p class="mt-4 text-sm text-emerald-700">
                Your password has been updated.
            </p>

        @endif

        <form method="POST"
              action="{{ url('/user/password') }}"
              class="mt-6 max-w-xl space-y-4">

            @csrf
            @method('PUT')

            @foreach([
                'current_password' => 'Current Password',
                'password' => 'New Password',
                'password_confirmation' => 'Confirm New Password',
            ] as $field => $label)

                <div x-data="{ visible: false }">

                    <label for="{{ $field }}"
                           class="mb-2 block text-sm
                                  font-semibold">

                        {{ $label }}

                    </label>

                    <div class="relative">

                        <input id="{{ $field }}"
                               name="{{ $field }}"
                               :type="visible ? 'text' : 'password'"
                               type="password"
                               required
                               autocomplete="{{ $field === 'current_password'
                                   ? 'current-password'
                                   : 'new-password' }}"
                               class="w-full rounded-xl
                                      border-slate-300 pr-20">

                        <button type="button"
                                @click="visible = !visible"
                                :aria-pressed="visible"
                                class="absolute right-3 top-3
                                       text-xs font-semibold
                                       text-slate-500"
                                x-text="visible ? 'Hide' : 'Show'">

                            Show

                        </button>

                    </div>

                    @error($field, 'updatePassword')

                        <p class="mt-1 text-xs text-red-600">
                            {{ $message }}
                        </p>

                    @enderror

                </div>

            @endforeach

            <p class="text-xs text-slate-500">
                Minimum of 12 characters.
                Changing your password will terminate
                other stored login sessions.
            </p>

            <button class="rounded-xl bg-emerald-600
                           px-5 py-3 text-sm font-semibold
                           text-white">

                Update Password

            </button>

        </form>

    </section>

    {{-- TWO-FACTOR AUTHENTICATION --}}

    @if($twoFactorAvailable)

        <section class="rounded-2xl border bg-white p-6">

            <h3 class="text-lg font-bold">
                Two-Factor Authentication
            </h3>

            <p class="mt-2 text-sm leading-6 text-slate-500">

                Add an extra layer of security by requiring
                an authenticator code when signing in.

            </p>

            <a href="{{ route('customer.security.two-factor') }}"
               class="mt-5 inline-block rounded-xl
                      border border-emerald-600
                      px-5 py-3 text-sm font-semibold
                      text-emerald-700">

                Manage Two-Factor Authentication

            </a>

        </section>

    @endif

    {{-- LOGIN SESSIONS --}}

    <section class="rounded-2xl border bg-white p-6">

        <h3 class="text-lg font-bold">
            Login Sessions
        </h3>

        <p class="mt-2 text-sm text-slate-500">

            Review recent login sessions associated
            with your EasySaveGH account.

        </p>

        @if($sessionManagementAvailable)

            <div class="mt-5 divide-y">

                @forelse($sessions as $session)

                    <div class="flex flex-wrap
                                items-start justify-between
                                gap-3 py-4">

                        <div class="min-w-0 flex-1">

                            <p class="break-words
                                      text-sm font-semibold">

                                {{ $session->device }}

                            </p>

                            <p class="mt-1 text-xs
                                      text-slate-500">

                                IP:
                                {{ $session->ip_address
                                    ?? 'Unavailable' }}

                            </p>

                            <p class="mt-1 text-xs
                                      text-slate-500">

                                Last activity:
                                {{ $session->last_activity
                                    ->diffForHumans() }}

                            </p>

                        </div>

                        @if($session->is_current)

                            <span class="rounded-full
                                         bg-emerald-50
                                         px-3 py-1 text-xs
                                         text-emerald-700">

                                Current Session

                            </span>

                        @endif

                    </div>

                @empty

                    <p class="py-4 text-sm text-slate-500">

                        No recent sessions available.

                    </p>

                @endforelse

            </div>

            <form method="POST"
                  action="{{ route(
                      'customer.security.sessions.destroy'
                  ) }}"
                  class="mt-5 max-w-xl space-y-3
                         border-t pt-5">

                @csrf
                @method('DELETE')

                <h4 class="font-semibold">
                    Log Out Other Devices
                </h4>

                <p class="text-xs text-slate-500">

                    Your current session will remain active.

                </p>

                <label for="session_password"
                       class="block text-sm font-medium">

                    Confirm Current Password

                </label>

                <input id="session_password"
                       type="password"
                       name="current_password"
                       autocomplete="current-password"
                       required
                       class="w-full rounded-xl
                              border-slate-300">

                @error('current_password')

                    <p class="text-xs text-red-600">
                        {{ $message }}
                    </p>

                @enderror

                <button class="rounded-xl border
                               border-red-300 px-5 py-3
                               text-sm font-semibold
                               text-red-700">

                    Log Out Other Sessions

                </button>

            </form>

        @else

            <p class="mt-4 text-sm text-slate-500">

                Device session management is
                currently unavailable.

            </p>

        @endif

    </section>

    {{-- REGISTERED CONTACT INFORMATION --}}

    <section class="rounded-2xl border bg-white p-6">

        <h3 class="text-lg font-bold">
            Account Contact Information
        </h3>

        <div class="mt-5 grid gap-5 sm:grid-cols-2">

            <div>

                <p class="text-xs text-slate-500">
                    Registered Email
                </p>

                <p class="mt-1 break-all font-semibold">
                    {{ $customer->email }}
                </p>

                <p class="mt-1 text-xs text-slate-500">

                    {{ $customer->hasVerifiedEmail()
                        ? 'Email verified'
                        : 'Email verification pending' }}

                </p>

            </div>

            <div>

                <p class="text-xs text-slate-500">
                    Registered Phone Number
                </p>

                <p class="mt-1 font-semibold">
                    {{ $customer->phone ?? 'Not provided' }}
                </p>

            </div>

        </div>

        <p class="mt-5 text-sm text-slate-500">

            To change your registered contact information,
            use the approved profile correction process
            under My Account.

        </p>

    </section>

    {{-- SECURITY ACTIVITY --}}

    <section class="rounded-2xl border bg-white p-6">

        <h3 class="text-lg font-bold">
            Recent Security Activity
        </h3>

        <p class="mt-2 text-sm text-slate-500">

            Review important recorded security events.

        </p>

        <div class="mt-5 divide-y">

            @forelse($securityEvents as $event)

                <div class="flex items-start
                            justify-between gap-3 py-4">

                    <div>

                        <p class="text-sm font-semibold">

                            {{ $event->description }}

                        </p>

                        <p class="mt-1 text-xs
                                  text-slate-500">

                            IP:
                            {{ $event->ip_address
                                ?? 'Unavailable' }}

                        </p>

                    </div>

                    <p class="text-right text-xs
                              text-slate-500">

                        {{ $event->occurred_at
                            ->timezone('Africa/Accra')
                            ->format('d M Y, H:i') }}

                    </p>

                </div>

            @empty

                <p class="py-4 text-sm text-slate-500">

                    No security activity has been
                    recorded yet.

                </p>

            @endforelse

        </div>

        {{ $securityEvents->links() }}

    </section>

    <section class="rounded-2xl border
                    bg-slate-50 p-5">

        <h3 class="text-sm font-bold">
            Keep Your Account Safe
        </h3>

        <p class="mt-2 text-xs leading-6 text-slate-500">

            Never share your password, Mobile Money PIN,
            authenticator codes or recovery codes.
            If you notice suspicious account activity,
            change your password, terminate other
            sessions and contact EasySaveGH support.

        </p>

    </section>

</div>

@endsection
