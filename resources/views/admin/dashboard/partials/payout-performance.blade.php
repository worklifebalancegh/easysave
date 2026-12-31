<section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h3 class="font-bold text-slate-900">Payout performance</h3>
        <a href="{{ route('admin.savings-payouts.index') }}" class="text-sm font-semibold text-emerald-700">Manage payout requests &rarr;</a>
    </div>
    <div class="mt-5 grid gap-4 sm:grid-cols-3">
        <div class="rounded-xl bg-slate-50 p-4">
            <p class="text-xs text-slate-500">Requested in selected period</p>
            <p class="mt-1 text-xl font-bold">{{ number_format($payouts['requested_count']) }}</p>
            <p class="mt-1 text-sm">GHS {{ $money($payouts['requested_amount']) }}</p>
        </div>
        <div class="rounded-xl bg-amber-50 p-4">
            <p class="text-xs text-slate-600">Outstanding requests now</p>
            <p class="mt-1 text-xl font-bold">{{ number_format($payouts['outstanding_count']) }}</p>
            <p class="mt-1 text-sm">GHS {{ $money($payouts['outstanding_amount']) }}</p>
        </div>
        <div class="rounded-xl bg-slate-50 p-4">
            <p class="text-xs text-slate-500">Recorded test settlements in period</p>
            <p class="mt-1 text-xl font-bold">{{ number_format($payouts['settled_count']) }}</p>
            <p class="mt-1 text-sm">GHS {{ $money($payouts['settled_amount']) }}</p>
        </div>
    </div>
    <p class="mt-3 text-xs text-slate-500">Request amounts are not posted liabilities. Settlements reflect recorded test postings, not actual payment transfers.</p>
    <details class="mt-5">
        <summary class="cursor-pointer text-sm font-semibold text-emerald-700">Current payout status breakdown</summary>
        <div class="mt-3 overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs text-slate-500">
                    <tr><th class="p-3">Status</th><th class="p-3 text-right">Requests</th><th class="p-3 text-right">Net request amount (GHS)</th></tr>
                </thead>
                <tbody class="divide-y">
                    @foreach($payouts['statuses'] as $status => $row)
                        <tr>
                            <td class="p-3"><a class="font-medium text-emerald-700" href="{{ route('admin.savings-payouts.index', ['status' => $status]) }}">{{ $row['label'] }}</a></td>
                            <td class="p-3 text-right">{{ number_format($row['count']) }}</td>
                            <td class="p-3 text-right">{{ $money($row['amount']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>
</section>
