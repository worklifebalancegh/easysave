<section class="overflow-hidden rounded-2xl border bg-white">
    <div class="flex flex-wrap items-start justify-between gap-3 p-5">
        <div><h3 class="font-bold">Customer support history</h3>
            <p class="mt-1 text-sm text-slate-500">{{ $supportSummary['open'] }} open / awaiting response · {{ $supportSummary['total'] }} total tickets</p>
        </div>
        <a href="{{ route('admin.support.index') }}" class="rounded-lg border px-4 py-2 text-sm font-semibold text-emerald-700">Support queue</a>
        <form method="GET" action="{{ route('admin.customers.show', $customer) }}" class="flex w-full flex-wrap items-end gap-3">
            <input name="tab" type="hidden" value="support">
            <div><label for="ticket_status" class="mb-1 block text-xs font-semibold">Ticket status</label>
                <select id="ticket_status" name="ticket_status" class="rounded-lg border-slate-300 text-sm">
                    <option value="">All tickets</option>
                    @foreach(\App\Enums\SupportTicketStatus::cases() as $status)
                        <option value="{{ $status->value }}" @selected(($filters['ticket_status'] ?? '') === $status->value)>{{ $status->label() }}</option>
                    @endforeach
                </select>
            </div>
            <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white">Apply</button>
        </form>
    </div>
    <div class="divide-y">
        @forelse($tickets as $ticket)
            <article class="flex flex-wrap justify-between gap-4 p-5">
                <div>
                    <h4 class="break-words font-bold">{{ $ticket->subject }}</h4>
                    <p class="mt-1 text-xs text-slate-500">{{ $ticket->ticket_number }} · {{ $ticket->category_label }} · {{ ucfirst($ticket->priority) }} priority</p>
                    <p class="mt-1 text-xs text-slate-500">Last activity {{ $ticket->last_message_at?->timezone('Africa/Accra')->format('d M Y H:i') ?? '—' }} · {{ $ticket->assignedOfficer?->name ?? 'Unassigned' }}</p>
                </div>
                <div class="text-right">
                    <p class="text-sm font-semibold">{{ $ticket->status->label() }}</p>
                    <a href="{{ route('admin.support.show', $ticket) }}" class="mt-2 inline-block text-sm font-semibold text-emerald-700">Open ticket</a>
                </div>
            </article>
        @empty
            <p class="p-8 text-center text-sm text-slate-500">No matching support tickets.</p>
        @endforelse
    </div>
    @if($tickets->hasPages())<div class="border-t p-4">{{ $tickets->links() }}</div>@endif
</section>
