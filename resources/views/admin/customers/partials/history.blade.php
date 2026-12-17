<section class="rounded-2xl border bg-white p-6">

    <h3 class="font-bold">Account Decision History</h3>

    <div class="mt-5 divide-y">

        @forelse($accountHistory as $review)

            <article class="py-5">

                <p class="font-semibold capitalize">

                    {{ $review->previous_status }}
                    &rarr;
                    {{ $review->new_status }}

                </p>

                <p class="mt-1 text-xs text-slate-500">

                    {{ $review->created_at?->format('d M Y H:i') }}

                    · Reviewed by

                    {{ $review->reviewer?->name
                        ?? 'Unavailable reviewer' }}

                </p>

                @if($review->reason)

                    <p class="mt-3 whitespace-pre-line text-sm">
                        {{ $review->reason }}
                    </p>

                @endif

            </article>

        @empty

            <p class="py-5 text-sm text-slate-500">
                No account review history recorded.
            </p>

        @endforelse

    </div>

    {{ $accountHistory->links() }}

</section>
