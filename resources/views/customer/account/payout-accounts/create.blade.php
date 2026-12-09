
@extends('layouts.customer')

@section('title', 'Add Payout Account')
@section('page_heading', 'Add Payout Account')

@section('dashboard-content')

<div class="mx-auto max-w-3xl space-y-6">

    <a href="{{ route('customer.payout-accounts.index') }}"
       class="text-sm font-semibold text-emerald-700">

        &larr; My Payout Accounts

    </a>

    <section class="rounded-2xl border bg-white p-6">

        <h2 class="text-xl font-bold">
            Register a Payout Account
        </h2>

        <p class="mt-2 text-sm leading-6 text-slate-500">

            Register your personal Mobile Money or bank
            account for future EasySaveGH payouts.

        </p>

    </section>

    @if($errors->any())

        <div class="rounded-xl bg-red-50 p-4
                    text-sm text-red-700">

            @foreach($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach

        </div>

    @endif

    <form method="POST"
          action="{{ route('customer.payout-accounts.store') }}"
          x-data="{
              type: @js(old('account_type', 'mobile_money')),
              provider: @js(old('provider_code', '')),
              confirmed: false,
              mobileProviders: @js($mobileMoneyProviders),
              banks: @js($banks),

              get providers() {
                  return this.type === 'mobile_money'
                      ? this.mobileProviders
                      : this.banks;
              }
          }"
          class="space-y-6 rounded-2xl border bg-white p-6">

        @csrf

        <div>

            <label class="mb-3 block text-sm font-semibold">
                Account Type
            </label>

            <div class="grid grid-cols-2 gap-3">

                <label class="cursor-pointer rounded-xl border p-4"
                       :class="type === 'mobile_money'
                           ? 'border-emerald-500 bg-emerald-50'
                           : 'border-slate-200'">

                    <input type="radio"
                           name="account_type"
                           value="mobile_money"
                           x-model="type"
                           @change="provider = ''">

                    <span class="ml-2 text-sm font-semibold">
                        Mobile Money
                    </span>

                </label>

                <label class="cursor-pointer rounded-xl border p-4"
                       :class="type === 'bank'
                           ? 'border-emerald-500 bg-emerald-50'
                           : 'border-slate-200'">

                    <input type="radio"
                           name="account_type"
                           value="bank"
                           x-model="type"
                           @change="provider = ''">

                    <span class="ml-2 text-sm font-semibold">
                        Bank Account
                    </span>

                </label>

            </div>

        </div>

        <div>

            <label class="mb-2 block text-sm font-semibold"
                   x-text="type === 'mobile_money'
                       ? 'Mobile Money Provider'
                       : 'Bank Name'">
            </label>

            <select name="provider_code"
                    x-model="provider"
                    required
                    class="w-full rounded-xl border-slate-300">

                <option value="">Select Institution</option>

                <template x-for="(label, code) in providers"
                          :key="code">

                    <option :value="code"
                            x-text="label">
                    </option>

                </template>

            </select>

        </div>

        <div>

            <label class="mb-2 block text-sm font-semibold">
                Account Holder Name
            </label>

            <input type="text"
                   name="account_holder_name"
                   maxlength="150"
                   required
                   autocomplete="off"
                   class="w-full rounded-xl border-slate-300">

            <p class="mt-2 text-xs text-slate-500">

                Enter the name registered with your bank
                or Mobile Money provider.

            </p>

        </div>

        <div>

            <label class="mb-2 block text-sm font-semibold"
                   x-text="type === 'mobile_money'
                       ? 'Mobile Money Number'
                       : 'Bank Account Number'">
            </label>

            <input type="text"
                   name="account_identifier"
                   inputmode="tel"
                   maxlength="40"
                   autocomplete="off"
                   required
                   :placeholder="type === 'mobile_money'
                       ? '024XXXXXXX'
                       : 'Enter account number'"
                   class="w-full rounded-xl border-slate-300">

        </div>

        <div x-show="type === 'bank'">

            <label class="mb-2 block text-sm font-semibold">
                Branch Name (Optional)
            </label>

            <input type="text"
                   name="branch_name"
                   maxlength="150"
                   autocomplete="off"
                   :disabled="type !== 'bank'"
                   class="w-full rounded-xl border-slate-300">

        </div>

        <div class="flex items-center justify-between
                    rounded-xl bg-slate-50 p-4 text-sm">

            <span class="text-slate-500">
                Account Currency
            </span>

            <span class="font-bold">
                GHS — Ghana Cedi
            </span>

        </div>

        <div class="rounded-xl bg-blue-50 p-4
                    text-sm leading-6 text-blue-800">

            Your account must be verified before it can
            be used for future payouts.

            EasySaveGH will never request your Mobile Money
            PIN, banking password or one-time password.

        </div>

        <label class="flex items-start gap-3 text-sm">

            <input type="checkbox"
                   name="confirm_ownership"
                   value="1"
                   x-model="confirmed"
                   required
                   class="mt-1 rounded text-emerald-600">

            <span>

                I confirm that this account belongs to me
                and that the information provided is accurate.

            </span>

        </label>

        <button type="submit"
                :disabled="!confirmed"
                class="w-full rounded-xl bg-emerald-600
                       px-5 py-3 font-semibold text-white
                       disabled:opacity-50">

            Register Payout Account

        </button>

    </form>

</div>

@endsection
