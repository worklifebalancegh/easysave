<?php

namespace App\Services\Finance;

use App\Models\FinancialReconciliationCheck;
use App\Models\FinancialReconciliationException;
use App\Models\FinancialReconciliationRun;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class ReconciliationCheckRecorder
{
    public function record(
        FinancialReconciliationRun $run,
        string $code,
        string $referenceType,
        int $referenceId,
        string $result,
        string $description,
        ?string $expected = null,
        ?string $actual = null,
        array $evidence = [],
        string $severity = 'high',
        int $version = 1
    ): FinancialReconciliationCheck {
        if (DB::transactionLevel() < 1) {
            throw new RuntimeException(
                'Checks must be recorded inside a reconciliation transaction.'
            );
        }

        if ($run->status !== 'running') {
            throw new RuntimeException(
                'Cannot append checks to a finalized run.'
            );
        }

        if (!in_array($result, [
            'passed',
            'failed',
            'not_evaluated',
        ], true)) {
            throw new InvalidArgumentException(
                'Invalid reconciliation result.'
            );
        }

        if (!in_array($severity, [
            'low',
            'medium',
            'high',
            'critical',
        ], true)) {
            throw new InvalidArgumentException(
                'Invalid exception severity.'
            );
        }

        $key = hash('sha256', json_encode([
            'code' => $code,
            'version' => $version,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'currency' => 'GHS',
            'scope' => $run->scope,
        ], JSON_THROW_ON_ERROR));

        $check = new FinancialReconciliationCheck();

        $check->forceFill([
            'financial_reconciliation_run_id' => $run->id,
            'check_code' => $code,
            'check_version' => $version,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'check_key' => $key,
            'result' => $result,
            'severity' => $severity,
            'description' => $description,
            'expected_amount' => $expected,
            'actual_amount' => $actual,
            'currency' => 'GHS',
            'evidence' => $evidence,
            'checked_at' => now(),
        ])->save();

        if ($result !== 'passed') {
            $exception = new FinancialReconciliationException();

            $exception->forceFill([
                'financial_reconciliation_run_id' => $run->id,
                'financial_reconciliation_check_id' => $check->id,
                'exception_code' => $code,
                'severity' => $severity,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'description' => $description,
                'expected_amount' => $expected,
                'actual_amount' => $actual,
                'status' => 'open',
            ])->save();
        }

        return $check;
    }
}
