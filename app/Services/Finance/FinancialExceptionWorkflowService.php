<?php

namespace App\Services\Finance;

use App\Models\FinancialExceptionActivity;
use App\Models\FinancialReconciliationException;
use App\Models\FinancialReconciliationRun;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FinancialExceptionWorkflowService
{
    public function __construct(
        private readonly ExceptionResolutionVerificationService $verification
    ) {}

    public function beginInvestigation(
        FinancialReconciliationException $exception,
        User $officer
    ): void {
        abort_unless(
            $officer->can('finance.exceptions.investigate'),
            403
        );

        DB::transaction(function () use ($exception, $officer) {
            $exception = $this->lock($exception);

            $this->requireStatus($exception, ['open']);

            $exception->forceFill([
                'status' => 'investigating',
                'investigated_by' => $officer->id,
                'investigation_started_at' => now(),
            ])->save();

            $this->activity(
                $exception,
                $officer,
                'investigation_started',
                'open',
                'investigating'
            );
        }, 3);
    }

    public function submitResolution(
        FinancialReconciliationException $exception,
        User $officer,
        string $notes,
        string $evidence,
        ?string $correctiveReference = null
    ): void {
        abort_unless(
            $officer->can('finance.exceptions.investigate'),
            403
        );

        DB::transaction(function () use (
            $exception,
            $officer,
            $notes,
            $evidence,
            $correctiveReference
        ) {
            $exception = $this->lock($exception);

            $this->requireStatus(
                $exception,
                ['investigating']
            );

            abort_unless(
                (int) $exception->investigated_by
                    === (int) $officer->id,
                403,
                'Only the assigned investigator can submit findings.'
            );

            $exception->forceFill([
                'status' => 'pending_approval',
                'investigation_notes' => $notes,
                'resolution_evidence' => $evidence,
                'corrective_reference' => $correctiveReference,
                'resolution_requested_by' => $officer->id,
                'resolution_requested_at' => now(),
                'rejected_by' => null,
                'rejected_at' => null,
                'rejection_reason' => null,
            ])->save();

            $this->activity(
                $exception,
                $officer,
                'resolution_submitted',
                'investigating',
                'pending_approval',
                $notes,
                [
                    'evidence' => $evidence,
                    'corrective_reference' => $correctiveReference,
                ]
            );
        }, 3);
    }

    // public function approveResolution(
    //     FinancialReconciliationException $exception,
    //     User $approver,
    //     string $approvalNote,
    //     int $confirmingRunId
    // ): void {
    //     abort_unless(
    //         $approver->can('finance.exceptions.resolve'),
    //         403
    //     );
    //
    //     DB::transaction(function () use (
    //         $exception,
    //         $approver,
    //         $approvalNote,
    //         $confirmingRunId
    //     ) {
    //         $exception = $this->lock($exception);
    //
    //         $this->requireStatus(
    //             $exception,
    //             ['pending_approval']
    //         );
    //
    //         abort_if(
    //             (int) $exception->investigated_by
    //                 === (int) $approver->id
    //             || (int) $exception->resolution_requested_by
    //                 === (int) $approver->id,
    //             403,
    //             'Resolution requires an independent approver.'
    //         );
    //
    //         /*
    //          * Require a subsequent completed reconciliation.
    //          * The confirming run must not reproduce the same
    //          * exception code and reference.
    //          *
    //          * This is an initial confirmation rule; see the
    //          * production caveat below for broader verification.
    //          */
    //         $confirmingRun = FinancialReconciliationRun::query()
    //             ->findOrFail($confirmingRunId);
    //
    //         abort_unless(
    //             $confirmingRun->status === 'completed'
    //             && $confirmingRun->completed_at !== null
    //             && $confirmingRun->started_at
    //                 > $exception->resolution_requested_at,
    //             422,
    //             'A later successful reconciliation is required.'
    //         );
    //
    //         abort_unless(
    //             ($confirmingRun->summary['scope'] ?? null)
    //                 === 'internal_ledger_reconciliation',
    //             422,
    //             'Incorrect reconciliation scope.'
    //         );
    //
    //         abort_unless(
    //             $confirmingRun->as_of_date->toDateString()
    //                 >= $exception->run->as_of_date->toDateString(),
    //             422,
    //             'Confirming reconciliation date is too early.'
    //         );
    //
    //         $stillPresent = DB::table(
    //             'financial_reconciliation_exceptions'
    //         )
    //             ->where(
    //                 'financial_reconciliation_run_id',
    //                 $confirmingRun->id
    //             )
    //             ->where(
    //                 'exception_code',
    //                 $exception->exception_code
    //             )
    //             ->where(
    //                 'reference_type',
    //                 $exception->reference_type
    //             )
    //             ->where(
    //                 'reference_id',
    //                 $exception->reference_id
    //             )
    //             ->exists();
    //
    //         abort_if(
    //             $stillPresent,
    //             422,
    //             'The discrepancy remains in the confirming run.'
    //         );
    //
    //         $exception->forceFill([
    //             'status' => 'resolved',
    //             'resolved_by' => $approver->id,
    //             'resolved_at' => now(),
    //             'resolution_note' => $approvalNote,
    //         ])->save();
    //
    //         $this->activity(
    //             $exception,
    //             $approver,
    //             'resolution_approved',
    //             'pending_approval',
    //             'resolved',
    //             $approvalNote,
    //             ['confirming_run_id' => $confirmingRun->id]
    //         );
    //     }, 3);
    // }

    
    public function approveResolution(
        FinancialReconciliationException $exception,
        User $approver,
        string $approvalNote,
        int $confirmingRunId
    ): void {
        abort_unless(
            $approver->can('finance.exceptions.resolve'),
            403
        );

        abort_unless(
            config('finance.exception_resolution_enabled', false),
            403,
            'Financial exception resolution is currently disabled.'
        );

        DB::transaction(function () use (
            $exception,
            $approver,
            $approvalNote,
            $confirmingRunId
        ) {
            $exception = $this->lock($exception);

            $this->requireStatus(
                $exception,
                ['pending_approval']
            );

            abort_if(
                (int) $exception->investigated_by
                    === (int) $approver->id
                || (int) $exception->resolution_requested_by
                    === (int) $approver->id,
                403,
                'Independent approval is required.'
            );

            $exception->load('originalCheck');

            $confirmingRun = FinancialReconciliationRun::query()
                ->findOrFail($confirmingRunId);

            $confirmingCheck = $this->verification->verify(
                $exception,
                $confirmingRun,
                $approver
            );

            $exception->forceFill([
                'status' => 'resolved',
                'confirming_check_id' => $confirmingCheck->id,
                'resolved_by' => $approver->id,
                'resolved_at' => now(),
                'resolution_note' => $approvalNote,
            ])->save();

            $this->activity(
                $exception,
                $approver,
                'resolution_approved',
                'pending_approval',
                'resolved',
                $approvalNote,
                [
                    'original_check_id' =>
                        $exception->financial_reconciliation_check_id,

                    'confirming_check_id' =>
                        $confirmingCheck->id,

                    'confirming_run_id' =>
                        $confirmingRun->id,
                ]
            );
        }, 3);
    }


    public function rejectResolution(
        FinancialReconciliationException $exception,
        User $approver,
        string $reason
    ): void {
        abort_unless(
            $approver->can('finance.exceptions.resolve'),
            403
        );

        DB::transaction(function () use (
            $exception,
            $approver,
            $reason
        ) {
            $exception = $this->lock($exception);

            $this->requireStatus(
                $exception,
                ['pending_approval']
            );

            abort_if(
                (int) $exception->resolution_requested_by
                    === (int) $approver->id
                || (int) $exception->investigated_by
                    === (int) $approver->id,
                403
            );

            $exception->forceFill([
                'status' => 'investigating',
                'rejected_by' => $approver->id,
                'rejected_at' => now(),
                'rejection_reason' => $reason,
            ])->save();

            $this->activity(
                $exception,
                $approver,
                'resolution_rejected',
                'pending_approval',
                'investigating',
                $reason
            );
        }, 3);
    }

    private function lock(
        FinancialReconciliationException $exception
    ): FinancialReconciliationException {
        app(\App\Services\Finance\FinancialOperationLock::class)->acquire(\App\Services\Finance\FinancialOperationLock::PAYOUT_INTEGRITY);
        return FinancialReconciliationException::query()
            ->with('run')
            ->lockForUpdate()
            ->findOrFail($exception->id);
    }

    private function requireStatus(
        FinancialReconciliationException $exception,
        array $allowed
    ): void {
        if (!in_array($exception->status, $allowed, true)) {
            throw ValidationException::withMessages([
                'status' => 'Invalid exception workflow transition.',
            ]);
        }
    }

    private function activity(
        FinancialReconciliationException $exception,
        User $actor,
        string $action,
        string $previousStatus,
        string $newStatus,
        ?string $note = null,
        array $metadata = []
    ): void {
        $activity = new FinancialExceptionActivity();

        $activity->forceFill([
            'financial_reconciliation_exception_id' =>
                $exception->id,
            'actor_id' => $actor->id,
            'action' => $action,
            'previous_status' => $previousStatus,
            'new_status' => $newStatus,
            'note' => $note,
            'metadata' => $metadata,
            'created_at' => now(),
        ])->save();
    }
}
