<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\FinancialReconciliationException;
use App\Models\FinancialReconciliationRun;

class FinancialReconciliationController extends Controller
{
    //
    public function index(Request $request)
    {
        abort_unless(
            $request->user()->can('finance.reconciliation.view'),
            403
        );

        $latestRun = FinancialReconciliationRun::query()
            ->latest('id')
            ->first();

        $runs = FinancialReconciliationRun::query()
            ->with('officer:id,name')
            ->latest('id')
            ->paginate(20);

        $openExceptions = FinancialReconciliationException::query()
            ->whereNotIn('status', ['resolved'])
            ->count();

        $pendingApprovals = FinancialReconciliationException::query()
            ->where('status', 'pending_approval')
            ->count();

        $recentExceptions = FinancialReconciliationException::query()
            ->with('run:id,run_reference,as_of_date')
            ->where('status', '!=', 'resolved')
            ->latest('id')
            ->limit(10)
            ->get();

        return view('admin.finance.reconciliation.index', compact(
            'latestRun',
            'runs',
            'openExceptions',
            'pendingApprovals',
            'recentExceptions'
        ));
    }

    public function show(
        Request $request,
        FinancialReconciliationRun $run
    ) {
        abort_unless(
            $request->user()->can('finance.reconciliation.view'),
            403
        );

        $run->load('officer:id,name');

        $checks = $run->checks()
            ->orderByDesc('id')
            ->paginate(50, ['*'], 'checks_page')
            ->withQueryString();

        $exceptions = $run->exceptions()
            ->orderByDesc('id')
            ->paginate(30);

        return view('admin.finance.reconciliation.show', compact(
            'run',
            'exceptions',
            'checks'
        ));
    }

}
