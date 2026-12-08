
<article class="flex h-full flex-col rounded-2xl
                border border-slate-200 bg-white p-5 shadow-sm
                transition hover:border-emerald-300
                hover:shadow-md">

    <div class="flex items-start justify-between gap-3">

        <div class="flex h-12 w-12 items-center
                    justify-center rounded-xl
                    bg-emerald-50 text-emerald-700">

            <svg xmlns="http://www.w3.org/2000/svg"
                 class="h-6 w-6"
                 fill="none"
                 viewBox="0 0 24 24"
                 stroke="currentColor"
                 stroke-width="1.5">

                <path stroke-linecap="round"
                      stroke-linejoin="round"
                      d="M8 2v4m8-4v4M3 10h18M5 4h14a2 2
                         0 012 2v14a2 2 0 01-2 2H5a2 2
                         0 01-2-2V6a2 2 0 012-2z"/>

            </svg>

        </div>

        <span class="rounded-full bg-slate-100
                     px-3 py-1 text-xs font-medium
                     text-slate-600">

            {{ $product->discovery_category }}

        </span>

    </div>

    <h3 class="mt-5 text-lg font-bold text-slate-900">

        {{ $product->name }}

    </h3>

    <p class="mt-2 flex-1 text-sm leading-6 text-slate-500">

        {{ $product->customer_description }}

    </p>

    <div class="mt-5 grid grid-cols-2 gap-4
                border-t border-slate-100 pt-5">

        <div>

            <p class="text-xs text-slate-500">
                Contribution Frequency
            </p>

            <p class="mt-1 text-sm font-semibold capitalize">

                {{ $product->frequency }}

            </p>

        </div>

        <div>

            <p class="text-xs text-slate-500">
                Number of Contributions
            </p>

            <p class="mt-1 text-sm font-semibold">

                {{ $product->periods }}

            </p>

        </div>

        <div>

            <p class="text-xs text-slate-500">
                Contribution Model
            </p>

            <p class="mt-1 text-sm font-semibold capitalize">

                {{ $product->amount_rule }}

            </p>

        </div>

        <div>

            <p class="text-xs text-slate-500">
                Starting Date
            </p>

            <p class="mt-1 text-sm font-semibold">

                {{ $product->start_label }}

            </p>

        </div>

    </div>

    <div class="mt-5 rounded-xl bg-slate-50 p-4">

        <p class="text-xs text-slate-500">

            {{ $product->amount_rule === 'incremental'
                ? 'Minimum Starting Contribution'
                : 'Minimum Contribution Per Period' }}

        </p>

        <p class="mt-1 text-xl font-bold text-emerald-700">

            GHS {{ number_format(
                $product->minimum_amount, 2
            ) }}

        </p>

    </div>

    <a href="{{ route(
            'customer.savings.create',
            $product
        ) }}"
       class="mt-5 inline-flex items-center justify-center
              rounded-xl bg-emerald-600 px-4 py-3
              text-sm font-semibold text-white
              hover:bg-emerald-700">

        Explore Savings Plan

    </a>

</article>
