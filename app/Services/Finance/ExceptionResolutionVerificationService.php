<?php

namespace App\Services\Finance;

use App\Models\FinancialReconciliationCheck;
use App\Models\FinancialReconciliationException;
use App\Models\FinancialReconciliationRun;
use App\Models\User;

class ExceptionResolutionVerificationService
{
    public function verify(
        FinancialReconciliationException $exception,
        FinancialReconciliationRun $confirmingRun,
        User $approver
    ): FinancialReconciliationCheck {
        abort_unless(
            $approver->can('finance.exceptions.resolve'),
            403
        );

        $original = $exception->originalCheck;
        $originalRun = $exception->run;

        abort_unless(
            $original !== null,
            422,
            'Legacy exception requires a separate investigation.'
        );

        abort_unless(
            $original->result === 'failed'
            || $original->result === 'not_evaluated',
            422,
            'Original reconciliation result is invalid.'
        );

        abort_unless(
            (int) $original->financial_reconciliation_run_id
                === (int) $originalRun->id,
            422,
            'Original check does not belong to the exception run.'
        );

        abort_unless(
            in_array($originalRun->status, [
                'completed',
                'completed_with_exceptions',
            ], true),
            422,
            'Original reconciliation was not finalized.'
        );

        abort_unless(
            in_array($confirmingRun->status, [
                'completed',
                'completed_with_exceptions',
            ], true)
            && $confirmingRun->completed_at !== null,
            422,
            'Confirming reconciliation is not finalized.'
        );

        abort_unless(
            $exception->resolution_requested_at !== null
            && $confirmingRun->snapshot_started_at !== null
            && $confirmingRun->snapshot_started_at
                ->greaterThan($exception->resolution_requested_at),
            422,
            'Confirming snapshot must follow the resolution request.'
        );

        abort_unless(
            $originalRun->scope !== null
            && $originalRun->scope === $confirmingRun->scope
            && $originalRun->engine_version
                === $confirmingRun->engine_version,
            422,
            'Reconciliation scopes or versions differ.'
        );

        abort_unless(
            $originalRun->cutoff_at !== null
            && $confirmingRun->cutoff_at !== null
            && $originalRun->cutoff_at->equalTo(
                $confirmingRun->cutoff_at
            ),
            422,
            'Confirming run must cover the same accounting cutoff.'
        );

        abort_if(
            (int) $confirmingRun->initiated_by
                === (int) $exception->investigated_by
            || (int) $confirmingRun->initiated_by
                === (int) $exception->resolution_requested_by,
            403,
            'Confirming reconciliation must be independently initiated.'
        );

        $confirmingCheck = $confirmingRun->checks()
            ->where('check_key', $original->check_key)
            ->where('check_code', $original->check_code)
            ->where('check_version', $original->check_version)
            ->where('reference_type', $original->reference_type)
            ->where('reference_id', $original->reference_id)
            ->where('currency', $original->currency)
            ->where('result', 'passed')
            ->first();

        abort_unless(
            $confirmingCheck !== null,
            422,
            'The original financial condition has not explicitly passed.'
        );

        return $confirmingCheck;
    }
}
