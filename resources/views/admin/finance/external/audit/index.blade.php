
@extends('layouts.admin')

@section('content')
<div class="space-y-6">

    <div>
        <h1 class="text-2xl font-bold">Financial Audit Trail</h1>

        <p class="text-sm text-gray-500">
            Permanent administrative financial activity records.
        </p>
    </div>

    <form method="GET"
          class="flex flex-wrap gap-3 rounded-xl border bg-white p-4">

        <input name="action"
               value="{{ request('action') }}"
               placeholder="Audit action"
               class="rounded-lg border-gray-300">

        <input name="actor_id"
               type="number"
               min="1"
               value="{{ request('actor_id') }}"
               placeholder="Officer ID"
               class="rounded-lg border-gray-300">

        <button class="rounded-lg bg-gray-900 px-4 py-2 text-white">
            Filter
        </button>

    </form>

    <div class="divide-y rounded-xl border bg-white">

        @forelse($events as $event)

            <div class="space-y-3 p-5">

                <div class="flex flex-wrap justify-between gap-3">

                    <div>
                        <p class="font-semibold">{{ $event->action }}</p>

                        <p class="text-sm text-gray-500">
                            {{ $event->actor?->name ?? 'System' }}
                        </p>
                    </div>

                    <p class="text-xs text-gray-500">
                        {{ $event->occurred_at->format('d M Y H:i:s') }}
                    </p>

                </div>

                <p class="text-sm">
                    {{ $event->subject_type }} #{{ $event->subject_id }}
                </p>

                <details>
                    <summary class="cursor-pointer text-sm text-emerald-700">
                        View audit evidence
                    </summary>

                    <pre class="mt-3 overflow-x-auto rounded-lg bg-gray-50 p-4 text-xs">{{ json_encode($event->metadata, JSON_PRETTY_PRINT) }}</pre>
                </details>

            </div>

        @empty

            <p class="p-8 text-center text-gray-500">
                No audit records found.
            </p>

        @endforelse

        <div class="p-4">
            {{ $events->links() }}
        </div>

    </div>
</div>
@endsection
