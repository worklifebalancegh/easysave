<section class="overflow-hidden rounded-2xl border bg-white">
    <div class="flex flex-wrap items-start justify-between gap-3 p-5">
        <div>
            <h3 class="font-bold">Administrative activity</h3>
            <p class="mt-1 text-sm text-slate-500">Recorded audit actions explicitly linked to this customer. Raw before/after snapshots are not shown here.</p>
        </div>
        <a href="{{ route('admin.audit-logs.index') }}" class="rounded-lg border px-4 py-2 text-sm font-semibold text-emerald-700">General audit register</a>
    </div>
    <div class="overflow-x-auto">
        <table class="min-w-full text-left text-sm">
            <thead class="bg-slate-50 text-xs text-slate-500"><tr>
                <th scope="col" class="p-4">Recorded at (GMT)</th>
                <th scope="col" class="p-4">Action</th>
                <th scope="col" class="p-4">Officer</th>
                <th scope="col" class="p-4">Record</th>
            </tr></thead>
            <tbody class="divide-y">
                @forelse($auditActivity as $log)
                    <tr>
                        <td class="whitespace-nowrap p-4">{{ $log->created_at?->timezone('Africa/Accra')->format('d M Y H:i') ?? '—' }}</td>
                        <td class="p-4 font-semibold">{{ str($log->action)->replace(['.', '_'], ' ')->title() }}</td>
                        <td class="p-4">{{ $log->actor?->name ?? 'Unavailable officer' }}</td>
                        <td class="p-4">{{ str($log->entity_type)->replace('_', ' ')->title() }} #{{ $log->entity_id }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="p-8 text-center text-slate-500">No audit activity explicitly linked to this customer.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($auditActivity->hasPages())<div class="border-t p-4">{{ $auditActivity->links() }}</div>@endif
</section>
