@extends('layouts.admin')

@section('title', 'Payment Settings')
@section('page_heading', 'Payment Settings')

@section('content')

<div class="space-y-6">
    <div class="rounded-2xl border bg-white p-6">
        <h2 class="text-xl font-bold">Official Receiving Accounts</h2>
        <p class="mt-2 text-sm text-slate-500">
            Only verified and activated accounts appear in the customer portal.
        </p>

        <div class="mt-4 rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-800">
            <p class="font-semibold">
                Receiving Account Setup
            </p>

            <ol class="mt-2 list-decimal space-y-1 pl-5">
                <li>Register the receiving account.</li>
                <li>Independently verify account ownership.</li>
                <li>Register its external financial account.</li>
                <li>Verify the external financial account.</li>
                <li>Activate the receiving account.</li>
            </ol>

            @can('finance.external-accounts.view')
                <a href="{{ route('admin.finance.external.accounts.index') }}"
                   class="mt-3 inline-block font-semibold underline">
                    Manage External Financial Accounts
                </a>
            @endcan
        </div>
    </div>

    @if($errors->any())
        <div class="rounded-xl bg-red-50 p-4 text-sm text-red-700">
            {{ $errors->first() }}
        </div>
    @endif

    @can('payment-destinations.create')
    <form method="POST"
          action="{{ route('admin.payment-destinations.store') }}"
          class="space-y-5 rounded-2xl border bg-white p-6" enctype="multipart/form-data">
        @csrf

        <h3 class="text-lg font-bold">Register Receiving Account</h3>

        <div>
            <label class="mb-2 block text-sm font-semibold">
                Account Label
            </label>
            <input name="name" value="{{ old('name') }}"
                   placeholder="EasySaveGH MTN MoMo"
                   required class="w-full rounded-xl border p-3">
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="mb-2 block text-sm font-semibold">
                    Provider
                </label>
                <select name="provider" required
                        class="w-full rounded-xl border p-3">
                    <option value="">Select Provider</option>
                    <option value="mtn">MTN MoMo</option>
                    <option value="telecel">Telecel Cash</option>
                    <option value="at">AT Money</option>
                </select>
            </div>

            <div>
                <label class="mb-2 block text-sm font-semibold">
                    Mobile Money Number
                </label>
                <input name="phone_number"
                       value="{{ old('phone_number') }}"
                       placeholder="024XXXXXXX"
                       required class="w-full rounded-xl border p-3">
            </div>
        </div>

        <div>
            <label class="mb-2 block text-sm font-semibold">
                Registered Account Name
            </label>
            <input name="account_name"
                   value="{{ old('account_name') }}"
                   required class="w-full rounded-xl border p-3">
        </div>

        <div>
            <label class="mb-2 block text-sm font-semibold">
                Proof of Account Ownership
            </label>

            <input
                type="file"
                name="ownership_evidence"
                accept=".pdf,.png,.jpg,.jpeg"
                required
                class="w-full rounded-xl border p-3"
            >

            <p class="mt-2 text-xs text-slate-500">
                Upload a provider-issued account confirmation or other
                authorized proof of ownership.
            </p>
        </div>

        <button class="rounded-xl bg-emerald-600 px-5 py-3 font-semibold text-white">
            Save Receiving Account
        </button>
    </form>
    @endcan

    <div class="overflow-x-auto rounded-2xl border bg-white">
        <table class="min-w-full text-left text-sm">
            <thead class="bg-slate-50">
                <tr>
                    <th class="p-4">Account</th>
                    <th class="p-4">Number</th>
                    <th class="p-4">Verification</th>
                    <th class="p-4">Financial Setup</th>
                    <th class="p-4">Availability</th>
                    <th class="p-4">Actions</th>
                </tr>
            </thead>

            <tbody class="divide-y">
                @forelse($destinations as $destination)
                    <tr>
                        <td class="p-4">
                            <p class="font-semibold">
                                {{ $destination->account_name }}
                            </p>
                            <p class="text-xs text-slate-500">
                                {{ strtoupper($destination->provider) }}
                            </p>
                        </td>

                        <td class="p-4 font-semibold">
                            {{ $destination->phone_number }}
                        </td>

                        <td class="p-4 capitalize">
                            {{ $destination->verification_status }}
                        </td>

                        <td class="p-4">

                            @php
                                $external = $destination->externalFinancialAccount;

                                $financialReady = $external
                                    && $external->status === 'active'
                                    && $external->verified_at !== null
                                    && $external->verified_by !== null
                                    && $external->created_by !== null
                                    && (int) $external->created_by
                                        !== (int) $external->verified_by
                                    && $external->account_type === 'mobile_money'
                                    && $external->currency === 'GHS'
                                    && $destination->currency === 'GHS'
                                    && $destination->ledger_account_id !== null
                                    && (int) $destination->ledger_account_id
                                        === (int) $external->ledger_account_id;
                            @endphp

                            @if(!$external)

                                <p class="text-xs font-semibold text-amber-700">
                                    Not Configured
                                </p>

                                @if($destination->verification_status === 'verified')

                                    @can('finance.external-accounts.create')

                                        <a href="{{ route(
                                                'admin.finance.external.accounts.create',
                                                ['destination' => $destination->id]
                                            ) }}"
                                           class="mt-2 inline-block text-xs
                                                  font-semibold text-blue-700">

                                            Configure Account

                                        </a>

                                    @endcan

                                @endif

                            @elseif($external->status === 'pending')

                                <p class="text-xs font-semibold text-amber-700">
                                    Awaiting Financial Verification
                                </p>

                            @elseif($financialReady)

                                <p class="text-xs font-semibold text-emerald-700">
                                    Financial Account Ready
                                </p>

                                <p class="mt-1 text-xs text-slate-500">

                                    GL: {{ $destination->ledgerAccount?->code }}

                                </p>

                            @else

                                <p class="text-xs font-semibold text-red-600">
                                    Financial Account Unavailable
                                </p>

                            @endif

                            @if($external)

                                @can('finance.external-accounts.view')

                                    <a href="{{ route(
                                            'admin.finance.external.accounts.show',
                                            $external
                                        ) }}"
                                       class="mt-2 block text-xs font-semibold text-blue-700">

                                        View Financial Account

                                    </a>

                                @endcan

                            @endif

                        </td>

                        <td class="p-4">
                            {{ $destination->is_active ? 'Active' : 'Inactive' }}
                        </td>

                        <td class="p-4">

                            @can('payment-destinations.verify')
                                @if($destination->verification_status === 'pending')
                                    <div class="space-y-3">
                                        <a
                                            href="{{ route('admin.payment-destinations.evidence', $destination) }}"
                                            class="block text-sm font-semibold text-blue-700"
                                        >
                                            Review Ownership Evidence
                                        </a>

                                        <form
                                            method="POST"
                                            action="{{ route('admin.payment-destinations.verify', $destination) }}"
                                            class="space-y-2"
                                        >
                                            @csrf
                                            @method('PATCH')

                                            <textarea
                                                name="verification_note"
                                                rows="3"
                                                minlength="20"
                                                required
                                                placeholder="Describe the independent ownership verification"
                                                class="w-64 rounded-lg border p-2 text-sm"
                                            ></textarea>

                                            <button
                                                type="submit"
                                                class="rounded-lg bg-emerald-600 px-3 py-2 text-xs font-semibold text-white"
                                            >
                                                Verify Account
                                            </button>
                                        </form>
                                    </div>
                                @endif
                            @endcan



                          @can('payment-destinations.activate')

                              @if($destination->is_active)

                                  <form method="POST"
                                        action="{{ route(
                                            'admin.payment-destinations.deactivate',
                                            $destination
                                        ) }}">

                                      @csrf
                                      @method('PATCH')

                                      <button class="font-semibold text-red-600">

                                          Deactivate

                                      </button>

                                  </form>

                              @elseif(
                                  $destination->verification_status === 'verified'
                                  && $financialReady
                                  && (int) $destination->verified_by
                                      !== (int) auth()->id()
                              )

                                  <form method="POST"
                                        action="{{ route(
                                            'admin.payment-destinations.activate',
                                            $destination
                                        ) }}">

                                      @csrf
                                      @method('PATCH')

                                      <button class="rounded-lg bg-emerald-600
                                                     px-4 py-2 text-xs
                                                     font-semibold text-white">

                                          Activate

                                      </button>

                                  </form>

                              @else

                                  <span class="text-xs text-slate-500">

                                      @if(!$financialReady)

                                          Complete financial setup first.

                                      @elseif(
                                          (int) $destination->verified_by
                                              === (int) auth()->id()
                                      )

                                          Requires a separate activating officer.

                                      @else

                                          Awaiting ownership verification.

                                      @endif

                                  </span>

                              @endif

                          @endcan

                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="p-8 text-center text-slate-500">
                            No receiving accounts configured.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $destinations->links() }}
</div>

@endsection
