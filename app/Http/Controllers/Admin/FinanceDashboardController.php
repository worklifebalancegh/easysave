<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CustomerLedgerEntry;
use App\Models\FinancialReconciliationException;
use App\Models\FinancialReconciliationRun;
use App\Models\LedgerTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FinanceDashboardController extends Controller
{
    //
    public function index()
    {
        $latestRun = FinancialReconciliationRun::query()
            ->latest('id')
            ->first();

        $openExceptions = FinancialReconciliationException::query()
            ->where('status', 'open')
            ->count();

        $recentJournals = LedgerTransaction::query()
            ->withCount('entries')
            ->latest('posted_at')
            ->limit(10)
            ->get();

        $totalCustomers = CustomerLedgerEntry::query()
            ->distinct('user_id')
            ->count('user_id');

        return view('admin.finance.index', compact(
            'latestRun',
            'openExceptions',
            'recentJournals',
            'totalCustomers'
        ));
    }

    public function ledger(Request $request)
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'type' => ['nullable', 'string', 'max:40'],
        ]);

        $journals = LedgerTransaction::query()
            ->with(['entries.account'])
            ->when(
                $data['from'] ?? null,
                fn ($query, $from) =>
                    $query->whereDate('posted_at', '>=', $from)
            )
            ->when(
                $data['to'] ?? null,
                fn ($query, $to) =>
                    $query->whereDate('posted_at', '<=', $to)
            )
            ->when(
                $data['type'] ?? null,
                fn ($query, $type) =>
                    $query->where('transaction_type', $type)
            )
            ->orderByDesc('posted_at')
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        return view('admin.finance.ledger', compact('journals'));
    }

    public function customers()
    {
        $entries = CustomerLedgerEntry::query()
            ->with([
                'customer:id,name',
                'challenge:id,name,challenge_code',
            ])
            ->orderBy('user_id')
            ->orderBy('savings_challenge_id')
            ->get();

        $balances = $entries
            ->groupBy(fn ($entry) =>
                $entry->user_id . ':' . $entry->savings_challenge_id
            )
            ->map(function ($group) {
                $first = $group->first();

                $balance = $group->sum(function ($entry) {
                    [$whole, $fraction] = explode(
                        '.',
                        (string) $entry->amount
                    );

                    $cents = ((int) $whole * 100)
                        + (int) $fraction;

                    return $entry->side === 'credit'
                        ? $cents : -$cents;
                });

                return [
                    'customer' => $first->customer,
                    'challenge' => $first->challenge,
                    'balance' => number_format(
                        $balance / 100,
                        2,
                        '.',
                        ''
                    ),
                ];
            })
            ->values();

        return view('admin.finance.customers', compact('balances'));
    }

}
