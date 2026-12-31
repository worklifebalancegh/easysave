
@php
    $restriction = match($customer->account_status) {

        'approved' => [
            'permission' => 'customers.suspend',
            'route' => 'admin.customers.suspend',
            'label' => 'Suspend Account',
            'description' =>
                'Restrict new financial participation under the existing account eligibility rules. '
                . 'Login access and recorded balances are not changed; previously submitted transactions retain their existing workflow.',
        ],

        'suspended' => [
            'permission' => 'customers.reinstate',
            'route' => 'admin.customers.reinstate',
            'label' => 'Reinstate Account',
            'description' =>
                'Restore approved account status. '
                . 'Existing KYC and login restrictions still apply.',
        ],

        default => null,
    };
@endphp

@if(
    $restriction
    && auth()->user()->can($restriction['permission'])
)

    <section class="rounded-2xl border border-amber-200
                    bg-white p-6">

        <h3 class="font-bold">Account Restrictions</h3>

        <p class="mt-2 text-sm text-slate-500">
            {{ $restriction['description'] }}
        </p>

        <form method="POST"
              action="{{ route(
                  $restriction['route'],
                  $customer
              ) }}"
              class="mt-5 space-y-4">

            @csrf
            @method('PATCH')

            <div>

                <label for="restriction_reason"
                       class="mb-2 block text-sm font-semibold">

                    Reason for Decision

                </label>

                <textarea id="restriction_reason"
                          name="reason"
                          required
                          minlength="20"
                          maxlength="1000"
                          rows="4"
                          class="w-full rounded-xl border-slate-300"
                          placeholder="Document the reason for this decision.">{{ old('reason') }}</textarea>

            </div>

            <label class="flex items-start gap-3 text-sm">

                <input type="checkbox"
                       name="confirmed"
                       value="1"
                       required
                       class="mt-1 rounded border-slate-300">

                <span>

                    I confirm that this administrative decision
                    is authorized and that the stated reason
                    is accurate.

                </span>

            </label>

            <button class="rounded-xl px-5 py-3
                           text-sm font-semibold text-white
                {{ $customer->account_status === 'approved'
                    ? 'bg-red-700'
                    : 'bg-emerald-700' }}">

                {{ $restriction['label'] }}

            </button>

        </form>

    </section>

@endif
