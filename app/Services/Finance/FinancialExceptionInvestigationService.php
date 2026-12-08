<?php

namespace App\Services\Finance;

use App\Models\FinancialReconciliationException;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class FinancialExceptionInvestigationService
{
    public function inspect(
        FinancialReconciliationException $exception,
        User $officer
    ): array {
        abort_unless(
            $officer->can('finance.reconciliation.view'),
            403
        );

        $paymentId = null;
        $journalId = null;
        $challengeId = null;
        $accountId = null;

        switch ($exception->reference_type) {
            case 'payments':
                $paymentId = $exception->reference_id;
                break;

            case 'ledger_transactions':
                $journalId = $exception->reference_id;
                break;

            case 'ledger_entries':
                $journalId = DB::table('ledger_entries')
                    ->where('id', $exception->reference_id)
                    ->value('ledger_transaction_id');
                break;

            case 'customer_ledger_entries':
                $source = DB::table('customer_ledger_entries')
                    ->where('id', $exception->reference_id)
                    ->first();

                $journalId = $source?->ledger_transaction_id;
                $challengeId = $source?->savings_challenge_id;
                break;

            case 'savings_challenges':
                $challengeId = $exception->reference_id;
                break;

            case 'ledger_accounts':
                $accountId = $exception->reference_id;
                break;
        }

        $journal = $journalId
            ? DB::table('ledger_transactions')
                ->where('id', $journalId)
                ->first()
            : null;

        if ($journal && $paymentId === null) {
            $paymentId = $journal->payment_id;
        }

        $payment = $paymentId
            ? DB::table('payments')
                ->where('id', $paymentId)
                ->first([
                    'id',
                    'user_id',
                    'savings_challenge_id',
                    'payment_code',
                    'amount',
                    'currency',
                    'status',
                    'method',
                    'verified_at',
                    'verified_by',
                    'payment_destination_id',
                ])
            : null;

        if (!$journal && $payment) {
            $journal = DB::table('ledger_transactions')
                ->where('payment_id', $payment->id)
                ->first();
        }

        if ($payment) {
            $challengeId = $payment->savings_challenge_id;
        }

        $reconciliation = $payment
            ? DB::table('payment_reconciliations')
                ->where('payment_id', $payment->id)
                ->first()
            : null;

        $wallet = $reconciliation
            ? DB::table('wallet_transactions')
                ->where(
                    'id',
                    $reconciliation->wallet_transaction_id
                )
                ->first([
                    'id',
                    'payment_destination_id',
                    'provider_transaction_id',
                    'amount',
                    'currency',
                    'status',
                    'recorded_by',
                    'verified_by',
                    'verified_at',
                ])
            : null;

        $entries = $journal
            ? DB::table('ledger_entries as e')
                ->join(
                    'ledger_accounts as a',
                    'a.id',
                    '=',
                    'e.ledger_account_id'
                )
                ->where(
                    'e.ledger_transaction_id',
                    $journal->id
                )
                ->get([
                    'e.id',
                    'a.code',
                    'a.name',
                    'e.side',
                    'e.amount',
                ])
            : collect();

        $subledger = $journal
            ? DB::table('customer_ledger_entries')
                ->where(
                    'ledger_transaction_id',
                    $journal->id
                )
                ->get()
            : collect();

        $allocations = $payment
            ? DB::table('contribution_allocations as a')
                ->join(
                    'savings_schedules as s',
                    's.id',
                    '=',
                    'a.savings_schedule_id'
                )
                ->where('a.payment_id', $payment->id)
                ->get([
                    'a.id',
                    'a.amount',
                    's.id as schedule_id',
                    's.period_number',
                    's.due_date',
                    's.expected_amount',
                    's.paid_amount',
                    's.status',
                ])
            : collect();

        $receipt = $payment
            ? DB::table('payment_receipts')
                ->where('payment_id', $payment->id)
                ->first([
                    'id',
                    'receipt_number',
                    'status',
                    'issued_at',
                ])
            : null;

        $challenge = $challengeId
            ? DB::table('savings_challenges')
                ->where('id', $challengeId)
                ->first([
                    'id',
                    'user_id',
                    'challenge_code',
                    'name',
                    'target_amount',
                    'total_contributed',
                    'status',
                ])
            : null;

        $account = $accountId
            ? DB::table('ledger_accounts')
                ->where('id', $accountId)
                ->first([
                    'id',
                    'code',
                    'name',
                    'type',
                    'currency',
                ])
            : null;

        return compact(
            'payment',
            'journal',
            'reconciliation',
            'wallet',
            'entries',
            'subledger',
            'allocations',
            'receipt',
            'challenge',
            'account'
        );
    }
}
