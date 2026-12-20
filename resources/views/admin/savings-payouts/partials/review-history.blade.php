
<section class="rounded-2xl border bg-white p-6">

    <h2 class="font-bold">
        Administrative Review History
    </h2>

    <div class="mt-5 space-y-5">

        @forelse(
            $payout->reviews->sortByDesc('id')
            as $review
        )

            <article class="rounded-xl border p-4">

                <div class="flex flex-wrap
                            justify-between gap-3">

                    <div>

                        <p class="font-semibold">

                            {{ str($review->decision)
                                ->replace('_', ' ')
                                ->title() }}

                        </p>

                        <p class="text-xs text-slate-500">

                            {{ $review->officer->name }}
                            · Round {{ $review->review_round }}

                        </p>

                    </div>

                    <p class="text-xs text-slate-500">

                        {{ $review->reviewed_at
                            ->timezone('Africa/Accra')
                            ->format('d M Y, h:i A') }}

                    </p>

                </div>

                <p class="mt-4 whitespace-pre-line
                          break-words text-sm text-slate-700">

                    {{ $review->remarks }}

                </p>

                @if($review->checklist)

                    <div class="mt-4 space-y-2">

                        @foreach($review->checklist as $check)

                            <p class="text-xs text-emerald-700">

                                &#10003;

                                {{
                                    config(
                                        'payouts.review_checklist.'.$check,
                                        $check
                                    )
                                }}

                            </p>

                        @endforeach

                    </div>

                @endif

            </article>

        @empty

            <p class="text-sm text-slate-500">

                No administrative decisions recorded.

            </p>

        @endforelse

    </div>

</section>
