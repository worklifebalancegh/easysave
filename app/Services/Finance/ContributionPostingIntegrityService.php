<?php

namespace App\Services\Finance;

use App\Models\LedgerTransaction;
use App\Models\PaymentReconciliation;
use App\Support\Money;
use RuntimeException;

class ContributionPostingIntegrityService
{
    public function __construct(
        private readonly ExternalLedgerAccountResolver $accountResolver
    ) {}

    public function assertValid(
        LedgerTransaction $journal
    ): void {

        $journal->load([
            'entries.account',
            'payment',
            'customerEntries',
            'contributionAttribution.externalAccount',
            'contributionAttribution.walletTransaction',
        ]);

        $this->require(
            $journal->transaction_type === 'contribution',
            'Expected a contribution journal.'
        );

        $payment = $journal->payment;

        $this->require(
            $payment !== null,
            'Contribution payment is missing.'
        );

        $this->require(
            $payment->method === 'manual_momo'
            && $payment->currency === 'GHS',
            'Invalid contribution payment method or currency.'
        );

        $this->require(
            $journal->entries->count() === 2,
            'Contribution journal must contain exactly two entries.'
        );

        $expected = Money::toPesewas(
            (string) $payment->amount
        );

        $this->require(
            $expected > 0,
            'Invalid contribution amount.'
        );

        $debit = $journal->entries
            ->where('side', 'debit');

        $credit = $journal->entries
            ->where('side', 'credit');

        $this->require(
            $debit->count() === 1
            && $credit->count() === 1,
            'Invalid contribution journal sides.'
        );

        $debit = $debit->first();

        $credit = $credit->first();

        $expectedAccount = $this->accountResolver
            ->resolveHistoricalContributionAccount(
                $journal
            );

        $this->require(
            (int) $debit->ledger_account_id
                === (int) $expectedAccount->id
            && $debit->account?->type === 'asset'
            && $debit->account?->currency === 'GHS',
            'Receiving wallet GL attribution mismatch.'
        );

        $this->require(
            $credit->account?->code === '2001'
            && $credit->account?->type === 'liability'
            && $credit->account?->currency === 'GHS',
            'Invalid customer savings liability account.'
        );

        $this->require(
            Money::toPesewas((string) $debit->amount)
                === $expected
            && Money::toPesewas((string) $credit->amount)
                === $expected,
            'Contribution journal amounts do not balance.'
        );

        $this->require(
            $journal->customerEntries->count() === 1,
            'Contribution must contain exactly one customer ledger entry.'
        );

        $subledger = $journal->customerEntries->first();

        $this->require(
            (int) $subledger->ledger_entry_id
                === (int) $credit->id

            && (int) $subledger->ledger_transaction_id
                === (int) $journal->id

            && (int) $subledger->user_id
                === (int) $payment->user_id

            && (int) $subledger->savings_challenge_id
                === (int) $payment->savings_challenge_id

            && $subledger->entry_type === 'contribution'

            && $subledger->side === 'credit'

            && Money::toPesewas(
                (string) $subledger->amount
            ) === $expected

            && $subledger->posted_at->equalTo(
                $journal->posted_at
            ),

            'Customer subledger attribution mismatch.'
        );

        $attribution = $journal->contributionAttribution;

        $this->require(
            $attribution !== null,
            'Contribution account attribution is missing.'
        );

        $externalAccount = $attribution->externalAccount;

        $wallet = $attribution->walletTransaction;

        $this->require(
            $externalAccount !== null
            && $wallet !== null,
            'Contribution external evidence is missing.'
        );

        $this->require(
            (int) $attribution->payment_id
                === (int) $payment->id

            && (int) $attribution->payment_destination_id
                === (int) $payment->payment_destination_id

            && (int) $attribution->ledger_account_id
                === (int) $debit->ledger_account_id

            && (int) $externalAccount->ledger_account_id
                === (int) $debit->ledger_account_id

            && (int) $externalAccount->payment_destination_id
                === (int) $payment->payment_destination_id

            && $attribution->currency === $payment->currency

            && Money::toPesewas(
                (string) $attribution->amount
            ) === $expected

            && $attribution->posted_at->equalTo(
                $journal->posted_at
            ),

            'External account attribution mismatch.'
        );

        $this->require(
            (int) $wallet->payment_destination_id
                === (int) $payment->payment_destination_id

            && $wallet->currency === $payment->currency

            && $wallet->transaction_type === 'credit'

            && Money::toPesewas(
                (string) $wallet->amount
            ) === $expected

            && in_array(
                $wallet->status,
                ['verified', 'consumed'],
                true
            ),

            'Verified wallet evidence mismatch.'
        );

        $reconciled = PaymentReconciliation::query()
            ->where('payment_id', $payment->id)
            ->where(
                'wallet_transaction_id',
                $wallet->id
            )
            ->exists();

        $this->require(
            $reconciled,
            'Contribution reconciliation evidence is missing.'
        );
    }

    private function require(
        bool $condition,
        string $message
    ): void {

        if (!$condition) {
            throw new RuntimeException($message);
        }
    }
}
