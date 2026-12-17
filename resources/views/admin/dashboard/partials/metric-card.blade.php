
<div class="rounded-2xl border border-slate-200
            bg-white p-5 shadow-sm">

    <div class="flex items-center justify-between gap-3">

        <p class="text-sm font-medium text-slate-500">
            {{ $label }}
        </p>

        @isset($icon)

            <span class="flex h-10 w-10 items-center
                         justify-center rounded-xl
                         bg-emerald-50 text-lg text-emerald-700">

                {{ $icon }}

            </span>

        @endisset

    </div>

    <h3 class="mt-3 break-words text-2xl
               font-bold text-slate-900">

        {{ $value }}

    </h3>

    @isset($description)

        <p class="mt-2 text-xs text-slate-500">
            {{ $description }}
        </p>

    @endisset

    @if(
        isset($route)
        && \Illuminate\Support\Facades\Route::has($route)
    )

        <a href="{{ route($route, $parameters ?? []) }}"
           class="mt-4 inline-flex text-xs
                  font-semibold text-emerald-700">

            View Details &rarr;

        </a>

    @endif

</div>
