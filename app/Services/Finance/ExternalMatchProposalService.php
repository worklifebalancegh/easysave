<?php

namespace App\Services\Finance;

use App\Enums\ExternalMatchProposalStatus;
use App\Models\ExternalMatchProposal;
use App\Models\ExternalStatementTransaction;
use App\Models\ExternalTransactionMatch;
use App\Models\LedgerEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ExternalMatchProposalService
{
    public function __construct(
        private readonly ExternalMatchCandidateService $candidates,
        private readonly ExternalTransactionMatchingService $matching,
        private readonly FinancialAuditService $audit
    ) {}

    public function propose(
        ExternalStatementTransaction $transaction,
        LedgerEntry $ledgerEntry,
        User $officer,
        string $notes
    ): ExternalMatchProposal {
        abort_unless(
            $officer->can('finance.external-matches.create') && $officer->is_active && $officer->hasVerifiedEmail()
            && !$officer->must_change_password && !$officer->hasRole('customer'),
            403
        );

        abort_unless(
            mb_strlen(trim($notes)) >= 20,
            422,
            'Supporting matching evidence is required.'
        );

        return DB::transaction(function () use (
            $transaction,
            $ledgerEntry,
            $officer,
            $notes
        ) {
            app(FinancialOperationLock::class)->acquire(FinancialOperationLock::PAYOUT_INTEGRITY);
            $transaction = ExternalStatementTransaction::query()
                ->lockForUpdate()
                ->findOrFail($transaction->id);

            $ledgerEntry = LedgerEntry::query()
                ->lockForUpdate()
                ->findOrFail($ledgerEntry->id);

            $candidate = $this->candidates
                ->findCandidates($transaction, (int) $ledgerEntry->id)
                ->first(
                    fn ($candidate) =>
                        (int) $candidate->ledger_entry_id
                            === (int) $ledgerEntry->id
                );

            abort_unless(
                $candidate,
                422,
                'Selected ledger entry is not an eligible candidate.'
            );

            app(ExternalStatementEvidenceIntegrityService::class)->assertValid($transaction->statement);

            $existingProposal = ExternalMatchProposal::query()
                ->where('status', 'pending')
                ->where(function ($query) use (
                    $transaction,
                    $ledgerEntry
                ) {
                    $query
                        ->where(
                            'external_statement_transaction_id',
                            $transaction->id
                        )
                        ->orWhere(
                            'ledger_entry_id',
                            $ledgerEntry->id
                        );
                })
                ->exists();

            abort_if(
                $existingProposal,
                422,
                'An active matching proposal already exists.'
            );

            $proposal = new ExternalMatchProposal();

            $proposal->forceFill([
                'proposal_reference' => (string) Str::uuid(),

                'external_statement_transaction_id' =>
                    $transaction->id,

                'ledger_entry_id' => $ledgerEntry->id,

                'proposed_amount' => $transaction->amount,

                'status' => ExternalMatchProposalStatus::Pending,

                'proposed_by' => $officer->id,

                'proposal_notes' => trim($notes),

                'proposed_at' => now(),

                'evidence_snapshot' => [
                    'provider_transaction_id' =>
                        $transaction->provider_transaction_id,

                    'external_account_id' =>
                        $transaction->external_financial_account_id,

                    'match_kind' => $transaction->direction->value === 'debit' ? 'test_payout' : 'contribution',
                    'disbursement_id' => $candidate->disbursement_id ?? null,
                    'payout_id' => $candidate->payout_id ?? null,
                    'wallet_transaction_id' =>
                        $candidate->wallet_transaction_id ?? null,

                    'payment_id' => $candidate->payment_id ?? null,

                    'journal_id' => $candidate->journal_id,

                    'ledger_entry_id' => $ledgerEntry->id,

                    'amount' => $transaction->amount,

                    'currency' => $transaction->currency,
                ],
            ])->save();

            return $proposal;

        }, 3);
    }

    public function approve(
        ExternalMatchProposal $proposal,
        User $verifier,
        string $notes
    ): ExternalMatchProposal {
        abort_unless(
            $verifier->can('finance.external-matches.verify'),
            403
        );

        abort_unless(
            mb_strlen(trim($notes)) >= 20,
            422,
            'Independent approval evidence is required.'
        );

        return DB::transaction(function () use (
            $proposal,
            $verifier,
            $notes
        ) {
            app(FinancialOperationLock::class)->acquire(FinancialOperationLock::PAYOUT_INTEGRITY);
            $proposal = ExternalMatchProposal::query()
                ->lockForUpdate()
                ->findOrFail($proposal->id);

            $this->assertReviewable($proposal, $verifier);

            $transaction = ExternalStatementTransaction::query()
                ->lockForUpdate()
                ->findOrFail(
                    $proposal->external_statement_transaction_id
                );

            $ledgerEntry = LedgerEntry::query()
                ->lockForUpdate()
                ->findOrFail($proposal->ledger_entry_id);

            abort_unless(
                bccomp(
                    $proposal->proposed_amount,
                    $transaction->amount,
                    2
                ) === 0,
                422,
                'Proposed amount no longer matches evidence.'
            );

            $candidate = $this->candidates
                ->findCandidates($transaction, (int) $ledgerEntry->id)
                ->first(
                    fn ($candidate) =>
                        (int) $candidate->ledger_entry_id
                            === (int) $ledgerEntry->id
                );

            abort_unless(
                $candidate,
                422,
                'Proposed match is no longer eligible.'
            );

            $proposer = User::query()
                ->findOrFail($proposal->proposed_by);

            $match = $this->matching->match(
                transaction: $transaction,
                ledgerEntry: $ledgerEntry,
                matcher: $proposer,
                verifier: $verifier,
                evidence: $proposal->proposal_notes
                    . "\n\nIndependent review:\n"
                    . trim($notes),
                proposal: $proposal
            );

            $proposal->forceFill([
                'status' => ExternalMatchProposalStatus::Approved,
                'reviewed_by' => $verifier->id,
                'review_notes' => trim($notes),
                'reviewed_at' => now(),
                'external_transaction_match_id' => $match->id,
            ])->save();

            $this->audit->record(
                actor: $verifier,
                action: 'external_match.approved',
                subjectType: 'external_match_proposal',
                subjectId: $proposal->id,
                metadata: [
                    'external_transaction_id' =>
                        $proposal->external_statement_transaction_id,

                    'ledger_entry_id' => $proposal->ledger_entry_id,

                    'finalized_match_id' => $match->id,

                    'proposed_by' => $proposal->proposed_by,

                    'amount' => $proposal->proposed_amount,
                ]
            );

            return $proposal;

        }, 3);
    }

    public function reject(
        ExternalMatchProposal $proposal,
        User $verifier,
        string $reason
    ): ExternalMatchProposal {
        abort_unless(
            $verifier->can('finance.external-matches.verify'),
            403
        );

        abort_unless(
            mb_strlen(trim($reason)) >= 20,
            422,
            'Rejection reason is required.'
        );

        return DB::transaction(function () use (
            $proposal,
            $verifier,
            $reason
        ) {
            $proposal = ExternalMatchProposal::query()
                ->lockForUpdate()
                ->findOrFail($proposal->id);

            $this->assertReviewable($proposal, $verifier);

            $proposal->forceFill([
                'status' => ExternalMatchProposalStatus::Rejected,
                'reviewed_by' => $verifier->id,
                'review_notes' => trim($reason),
                'reviewed_at' => now(),
            ])->save();

            return $proposal;

        }, 3);
    }

    private function assertReviewable(
        ExternalMatchProposal $proposal,
        User $verifier
    ): void {
        abort_unless(
            $proposal->status
                === ExternalMatchProposalStatus::Pending,
            422,
            'Proposal has already been finalized.'
        );

        abort_if(
            (int) $proposal->proposed_by === (int) $verifier->id,
            403,
            'You cannot approve or reject your own proposal.'
        );
    }
}
