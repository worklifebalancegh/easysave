<?php

namespace App\Http\Controllers\Admin\Finance;

use App\Http\Controllers\Controller;
use App\Models\ExternalFinancialAccount;
use App\Models\ExternalMatchProposal;
use App\Models\ExternalReconciliationRun;
use App\Models\ExternalStatement;
use App\Models\ExternalStatementTransaction;

class ExternalFinanceDashboardController extends Controller
{
    public function index()
    {
        $accounts = ExternalFinancialAccount::query()
            ->with('ledgerAccount')
            ->latest()
            ->paginate(15);

        $metrics = [
            'active_accounts' => ExternalFinancialAccount::query()
                ->where('status', 'active')
                ->count(),

            'pending_accounts' => ExternalFinancialAccount::query()
                ->where('status', 'pending')
                ->count(),

            'pending_statements' => ExternalStatement::query()
                ->where('status', 'pending_verification')
                ->count(),

            'pending_matches' => ExternalMatchProposal::query()
                ->where('status', 'pending')
                ->count(),

            'unmatched_transactions' =>
                ExternalStatementTransaction::query()
                    ->whereHas('statement', function ($query) {
                        $query->where('status', 'verified');
                    })
                    ->whereDoesntHave('match')
                    ->count(),
        ];

        $recentRuns = ExternalReconciliationRun::query()
            ->with('statement.account')
            ->latest('completed_at')
            ->limit(10)
            ->get();

        return view(
            'admin.finance.external.index',
            compact(
                'accounts',
                'metrics',
                'recentRuns'
            )
        );
    }
}
