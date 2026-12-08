<?php

namespace App\Http\Controllers\Admin\Finance;

use App\Http\Controllers\Controller;
use App\Models\ExternalReconciliationRun;
use App\Models\ExternalStatement;
use App\Services\Finance\ExternalCashReconciliationService;
use Illuminate\Http\Request;

class ExternalReconciliationController extends Controller
{
    public function run(
        Request $request,
        ExternalStatement $statement,
        ExternalCashReconciliationService $service
    ) {
        $run = $service->run(
            $statement,
            $request->user()
        );

        return redirect()
            ->route(
                'admin.finance.external.reconciliation.show',
                $run
            )
            ->with(
                'success',
                'External reconciliation completed.'
            );
    }

    public function show(ExternalReconciliationRun $run)
    {
        $run->load('statement.account');

        $findings = $run->findings()
            ->orderByDesc('id')
            ->paginate(50);

        return view(
            'admin.finance.external.reconciliation.show',
            compact('run', 'findings')
        );
    }

}
