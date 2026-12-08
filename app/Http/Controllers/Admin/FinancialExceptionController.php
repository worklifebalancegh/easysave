<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FinancialReconciliationException;
use App\Services\Finance\FinancialExceptionWorkflowService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Services\Finance\FinancialExceptionInvestigationService;


class FinancialExceptionController extends Controller
{
    //
    public function __construct(
        private readonly FinancialExceptionWorkflowService $workflow,
        private readonly FinancialExceptionInvestigationService $investigation
    ) {}

    public function index(Request $request)
    {
        abort_unless(
            $request->user()->can('finance.reconciliation.view'),
            403
        );

        $filters = $request->validate([
            'status' => [
                'nullable',
                Rule::in([
                    'open',
                    'investigating',
                    'pending_approval',
                    'resolved',
                ]),
            ],
            'severity' => [
                'nullable',
                Rule::in(['low', 'medium', 'high', 'critical']),
            ],
            'code' => ['nullable', 'string', 'max:60'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $exceptions = FinancialReconciliationException::query()
            ->with('run:id,run_reference,as_of_date')
            ->when(
                $filters['status'] ?? null,
                fn ($q, $v) => $q->where('status', $v)
            )
            ->when(
                $filters['severity'] ?? null,
                fn ($q, $v) => $q->where('severity', $v)
            )
            ->when(
                $filters['code'] ?? null,
                fn ($q, $v) => $q->where('exception_code', $v)
            )
            ->when(
                $filters['date'] ?? null,
                fn ($q, $v) => $q->whereHas(
                    'run',
                    fn ($r) => $r->whereDate('as_of_date', $v)
                )
            )
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        return view('admin.finance.exceptions.index', compact(
            'exceptions',
            'filters'
        ));
    }

    // public function show(
    //     Request $request,
    //     FinancialReconciliationException $exception
    // ) {
    //     abort_unless(
    //         $request->user()->can('finance.reconciliation.view'),
    //         403
    //     );
    //
    //     $exception->load([
    //         'run.officer:id,name',
    //         'investigator:id,name',
    //         'resolutionRequester:id,name',
    //         'resolver:id,name',
    //         'activities.actor:id,name',
    //     ]);
    //
    //     return view('admin.finance.exceptions.show', compact(
    //         'exception'
    //     ));
    // }


    public function show(
        Request $request,
        FinancialReconciliationException $exception
    ) {
        abort_unless(
            $request->user()->can(
                'finance.reconciliation.view'
            ),
            403
        );

        $exception->load([
            'run.officer:id,name',
            'investigator:id,name',
            'resolutionRequester:id,name',
            'resolver:id,name',
            'activities.actor:id,name',
            'originalCheck',
            'confirmingCheck',
        ]);

        $financialRecords = $this->investigation->inspect(
            $exception,
            $request->user()
        );

        return view(
            'admin.finance.exceptions.show',
            compact('exception', 'financialRecords')
        );
    }


    public function investigate(
        Request $request,
        FinancialReconciliationException $exception
    ) {
        $this->workflow->beginInvestigation(
            $exception,
            $request->user()
        );

        return back()->with(
            'success',
            'Investigation started.'
        );
    }

    public function submit(
        Request $request,
        FinancialReconciliationException $exception
    ) {
        $data = $request->validate([
            'investigation_notes' => [
                'required', 'string', 'min:20', 'max:10000',
            ],
            'resolution_evidence' => [
                'required', 'string', 'min:20', 'max:10000',
            ],
            'corrective_reference' => [
                'nullable', 'string', 'max:120',
            ],
        ]);

        $this->workflow->submitResolution(
            $exception,
            $request->user(),
            $data['investigation_notes'],
            $data['resolution_evidence'],
            $data['corrective_reference'] ?? null
        );

        return back()->with(
            'success',
            'Resolution submitted for independent approval.'
        );
    }

    public function approve(
        Request $request,
        FinancialReconciliationException $exception
    ) {
        $data = $request->validate([
            'approval_note' => [
                'required', 'string', 'min:20', 'max:5000',
            ],
            'confirming_run_id' => [
                'required',
                'integer',
                'exists:financial_reconciliation_runs,id',
            ],
        ]);

        $this->workflow->approveResolution(
            $exception,
            $request->user(),
            $data['approval_note'],
            (int) $data['confirming_run_id']
        );

        return back()->with(
            'success',
            'Exception resolution approved.'
        );
    }

    public function reject(
        Request $request,
        FinancialReconciliationException $exception
    ) {
        $data = $request->validate([
            'reason' => [
                'required', 'string', 'min:20', 'max:5000',
            ],
        ]);

        $this->workflow->rejectResolution(
            $exception,
            $request->user(),
            $data['reason']
        );

        return back()->with(
            'success',
            'Resolution returned for further investigation.'
        );
    }

}
