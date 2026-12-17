
<section class="rounded-2xl border border-slate-200
                bg-white p-6 shadow-sm">

    <h3 class="font-bold text-slate-900">
        Operational Attention
    </h3>

    <p class="mt-1 text-xs text-slate-500">
        Current outstanding operational activities
    </p>

    <div class="mt-5 divide-y divide-slate-100">

        @forelse($queues as $queue)

            <div class="flex items-center
                        justify-between gap-3 py-4">

                <div class="min-w-0">

                    <p class="text-sm font-medium text-slate-700">
                        {{ $queue['label'] }}
                    </p>

                    @if(
                        \Illuminate\Support\Facades\Route::has(
                            $queue['route']
                        )
                    )

                        <a href="{{ route(
                            $queue['route'],
                            $queue['parameters'] ?? []
                        ) }}"
                           class="mt-1 inline-block text-xs
                                  font-semibold text-emerald-700">

                            View Queue &rarr;

                        </a>

                    @endif

                </div>

                <span class="min-w-[40px] rounded-lg
                             px-3 py-2 text-center text-sm font-bold
                             {{ $queue['count'] > 0
                                ? 'bg-amber-50 text-amber-700'
                                : 'bg-emerald-50 text-emerald-700' }}">

                    {{ number_format($queue['count']) }}

                </span>

            </div>

        @empty

            <p class="py-5 text-sm text-slate-500">

                No operational queues are available
                under your current permissions.

            </p>

        @endforelse

    </div>

</section>
