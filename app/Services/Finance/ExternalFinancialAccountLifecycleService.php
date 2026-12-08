<?php

namespace App\Services\Finance;

use App\Models\ExternalFinancialAccount;
use App\Models\ExternalFinancialAccountReview;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ExternalFinancialAccountLifecycleService
{
    public function __construct(
        private readonly FinancialAuditService $audit,
        private readonly PaymentDestinationIdentityService $identity
    ) {}

    public function reject(
        ExternalFinancialAccount $account,
        User $officer,
        string $reason
    ): ExternalFinancialAccount {
        return $this->transition(
            $account,
            $officer,
            'pending',
            'closed',
            'rejected',
            $reason
        );
    }

    public function suspend(
        ExternalFinancialAccount $account,
        User $officer,
        string $reason
    ): ExternalFinancialAccount {
        return $this->transition(
            $account,
            $officer,
            'active',
            'suspended',
            'suspended',
            $reason
        );
    }

    public function reactivate(
        ExternalFinancialAccount $account,
        User $officer,
        string $reason
    ): ExternalFinancialAccount {
        return $this->transition(
            $account,
            $officer,
            'suspended',
            'active',
            'reactivated',
            $reason
        );
    }

    public function close(
        ExternalFinancialAccount $account,
        User $officer,
        string $reason
    ): ExternalFinancialAccount {
        return $this->transition(
            $account,
            $officer,
            'suspended',
            'closed',
            'closed',
            $reason
        );
    }

    private function transition(
        ExternalFinancialAccount $account,
        User $officer,
        string $expectedStatus,
        string $newStatus,
        string $decision,
        string $reason
    ): ExternalFinancialAccount {

        $permission = match ($decision) {
            'rejected' => 'finance.external-accounts.verify',
            'suspended' => 'finance.external-accounts.suspend',
            'reactivated' => 'finance.external-accounts.reactivate',
            'closed' => 'finance.external-accounts.close',
        };

        abort_unless($officer->can($permission), 403);

        $reason = trim($reason);

        abort_unless(
            mb_strlen($reason) >= 20
            && mb_strlen($reason) <= 3000,
            422,
            'A detailed reason is required.'
        );

        return DB::transaction(function () use (
            $account,
            $officer,
            $expectedStatus,
            $newStatus,
            $decision,
            $reason
        ) {

            $account = ExternalFinancialAccount::query()
                ->lockForUpdate()
                ->findOrFail($account->id);

            abort_unless(
                $account->status === $expectedStatus,
                422,
                'Invalid account status transition.'
            );

            if ($decision === 'rejected') {
                abort_if(
                    (int) $account->created_by === (int) $officer->id,
                    403,
                    'Independent account review required.'
                );
            }

            if ($decision === 'reactivated') {

                $lastSuspension = $account->reviews()
                    ->where('decision', 'suspended')
                    ->orderByDesc('id')
                    ->first();

                abort_unless(
                    $lastSuspension
                    && (int) $lastSuspension->reviewed_by
                        !== (int) $officer->id,
                    403,
                    'Independent reactivation required.'
                );

                $this->identity->assertAccountMapping($account);
            }

            if ($decision === 'closed') {
                $this->assertEligibleForClosure($account);
            }

            $account->forceFill([
                'status' => $newStatus,
            ])->save();

            $review = new ExternalFinancialAccountReview();

            $review->forceFill([
                'external_financial_account_id' => $account->id,
                'reviewed_by' => $officer->id,
                'decision' => $decision,
                'notes' => $reason,
                'evidence' => [
                    'previous_status' => $expectedStatus,
                    'new_status' => $newStatus,
                ],
                'created_at' => now(),
            ])->save();

            $this->audit->record(
                actor: $officer,
                action: 'external_account.' . $decision,
                subjectType: 'external_financial_account',
                subjectId: $account->id,
                metadata: [
                    'previous_status' => $expectedStatus,
                    'new_status' => $newStatus,
                    'review_id' => $review->id,
                ]
            );

            return $account;

        }, 3);
    }

    private function assertEligibleForClosure(
        ExternalFinancialAccount $account
    ): void {

        $balance = DB::table('ledger_entries as e')
            ->join(
                'ledger_transactions as j',
                'j.id',
                '=',
                'e.ledger_transaction_id'
            )
            ->where('e.ledger_account_id', $account->ledger_account_id)
            ->whereNotNull('j.posted_at')
            ->selectRaw("
                COALESCE(SUM(
                    CASE
                        WHEN e.side = 'debit' THEN e.amount
                        ELSE -e.amount
                    END
                ), 0) AS balance
            ")
            ->value('balance');

        abort_unless(
            bccomp((string) $balance, '0.00', 2) === 0,
            422,
            'The financial account still has a ledger balance.'
        );

        $pendingStatements = DB::table('external_statements')
            ->where('external_financial_account_id', $account->id)
            ->where('status', 'pending_verification')
            ->exists();

        abort_if(
            $pendingStatements,
            422,
            'Pending statement reviews must be completed.'
        );

        $pendingMatches = DB::table('external_match_proposals as p')
            ->join(
                'external_statement_transactions as t',
                't.id',
                '=',
                'p.external_statement_transaction_id'
            )
            ->where('t.external_financial_account_id', $account->id)
            ->where('p.status', 'pending')
            ->exists();

        abort_if(
            $pendingMatches,
            422,
            'Pending matching proposals must be completed.'
        );

        // Fail closed until the final closure reconciliation
        // and outstanding-payment checks are implemented.
        abort(
            422,
            'Final account closure controls are not yet enabled.'
        );
    }
}
