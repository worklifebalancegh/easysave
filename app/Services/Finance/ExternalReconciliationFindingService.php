<?php

namespace App\Services\Finance;

use App\Models\ExternalReconciliationFinding;
use App\Models\ExternalReconciliationRun;
use Illuminate\Support\Facades\DB;

class ExternalReconciliationFindingService
{
    public function record(
        ExternalReconciliationRun $run,
        string $code,
        string $severity,
        string $subjectType,
        int $subjectId,
        string $description,
        ?string $expectedAmount = null,
        ?string $actualAmount = null,
        array $evidence = []
    ): ExternalReconciliationFinding {

        abort_unless(
            DB::transactionLevel() > 0,
            500,
            'Finding must belong to a reconciliation transaction.'
        );

        $key = hash(
            'sha256',
            $code . ':' . $subjectType . ':' . $subjectId
        );

        $finding = new ExternalReconciliationFinding();

        $finding->forceFill([
            'external_reconciliation_run_id' => $run->id,

            'finding_key' => $key,

            'exception_code' => $code,

            'severity' => $severity,

            'subject_type' => $subjectType,

            'subject_id' => $subjectId,

            'description' => $description,

            'expected_amount' => $expectedAmount,

            'actual_amount' => $actualAmount,

            'evidence' => $evidence,

            'created_at' => now(),
        ])->save();

        return $finding;
    }
}
