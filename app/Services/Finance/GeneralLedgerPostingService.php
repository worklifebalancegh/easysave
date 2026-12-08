<?php

namespace App\Services\Finance;

use App\Models\ContributionAccountAttribution;
use App\Models\CustomerLedgerEntry;
use App\Models\LedgerAccount;
use App\Models\LedgerEntry;
use App\Models\LedgerTransaction;
use App\Models\Payment;
use App\Models\PaymentReconciliation;
use App\Models\WalletTransaction;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class GeneralLedgerPostingService
{
    public function __construct(
        private readonly ExternalLedgerAccountResolver $accountResolver,
        private readonly ContributionPostingIntegrityService $integrity,
        private readonly LedgerJournalSealService $sealing
    ) {}

    public function postContribution(
        Payment $payment,
        int $officerId
    ): LedgerTransaction {

        if (DB::transactionLevel() < 1) {

            throw new RuntimeException(
                'Contribution posting requires an active transaction.'
            );
        }

        $payment = Payment::query()
            ->lockForUpdate()
            ->findOrFail($payment->id);

        abort_unless(
            $payment->status === 'pending'
            && $payment->method === 'manual_momo'
            && $payment->currency === 'GHS',
            422,
            'Payment is not eligible for contribution posting.'
        );

        $amount = Money::toPesewas(
            (string) $payment->amount
        );

        abort_unless(
            $amount > 0,
            422,
            'Invalid contribution amount.'
        );

        $eventKey =
            'contribution:payment:' . $payment->id;

        abort_if(
            LedgerTransaction::query()
                ->where('event_key', $eventKey)
                ->orWhere('payment_id', $payment->id)
                ->exists(),
            409,
            'Payment has already been posted.'
        );

        $reconciliation = PaymentReconciliation::query()
            ->where('payment_id', $payment->id)
            ->lockForUpdate()
            ->firstOrFail();

        $wallet = WalletTransaction::query()
            ->lockForUpdate()
            ->findOrFail(
                $reconciliation->wallet_transaction_id
            );

        abort_unless(
            $wallet->status === 'verified'

            && $wallet->transaction_type === 'credit'

            && (int) $wallet->payment_destination_id
                === (int) $payment->payment_destination_id

            && $wallet->currency === $payment->currency

            && Money::toPesewas(
                (string) $wallet->amount
            ) === $amount

            && $wallet->verified_at !== null

            && $wallet->verified_by !== null

            && $wallet->recorded_by !== null

            && (int) $wallet->recorded_by
                !== (int) $wallet->verified_by

            && $reconciliation->matched_by !== null,

            422,
            'Verified wallet evidence is invalid.'
        );

        abort_if(
            in_array(
                $officerId,
                [
                    (int) $wallet->recorded_by,
                    (int) $wallet->verified_by,
                    (int) $reconciliation->matched_by,
                ],
                true
            ),
            403,
            'Independent posting officer is required.'
        );

        $externalAccount =
            $this->accountResolver
                ->resolveExternalAccount($payment);

        $walletAccount =
            $externalAccount->ledgerAccount()
                ->lockForUpdate()
                ->firstOrFail();

        $liabilityAccount = LedgerAccount::query()
            ->where('code', '2001')
            ->where('currency', 'GHS')
            ->lockForUpdate()
            ->firstOrFail();

        if (
            $walletAccount->type !== 'asset'
            || $liabilityAccount->type !== 'liability'
            || (int) $walletAccount->id
                === (int) $liabilityAccount->id
        ) {

            throw new RuntimeException(
                'Invalid contribution ledger accounts.'
            );
        }

        $postedAt = now()->startOfSecond();

        $decimalAmount = Money::toDecimal($amount);

        $journal = new LedgerTransaction();

        $journal->forceFill([
            'event_key' => $eventKey,

            'payment_id' => $payment->id,

            'transaction_type' => 'contribution',

            'description' =>
                'Verified savings contribution: '
                . $payment->payment_code,

            'posted_by' => $officerId,

            'posted_at' => $postedAt,
        ])->save();

        $debit = new LedgerEntry();

        $debit->forceFill([
            'ledger_transaction_id' => $journal->id,

            'ledger_account_id' => $walletAccount->id,

            'side' => 'debit',

            'amount' => $decimalAmount,
        ])->save();

        $credit = new LedgerEntry();

        $credit->forceFill([
            'ledger_transaction_id' => $journal->id,

            'ledger_account_id' => $liabilityAccount->id,

            'side' => 'credit',

            'amount' => $decimalAmount,
        ])->save();

        $subledger = new CustomerLedgerEntry();

        $subledger->forceFill([
            'ledger_transaction_id' => $journal->id,

            'ledger_entry_id' => $credit->id,

            'user_id' => $payment->user_id,

            'savings_challenge_id' =>
                $payment->savings_challenge_id,

            'entry_type' => 'contribution',

            'side' => 'credit',

            'amount' => $decimalAmount,

            'posted_at' => $postedAt,
        ])->save();

        $attribution =
            new ContributionAccountAttribution();

        $attribution->forceFill([
            'ledger_transaction_id' => $journal->id,

            'payment_id' => $payment->id,

            'external_financial_account_id' =>
                $externalAccount->id,

            'payment_destination_id' =>
                $payment->payment_destination_id,

            'ledger_account_id' =>
                $walletAccount->id,

            'wallet_transaction_id' =>
                $wallet->id,

            'account_code' =>
                $externalAccount->account_code,

            'ledger_account_code' =>
                $walletAccount->code,

            'provider' =>
                $externalAccount->provider,

            'currency' => $payment->currency,

            'amount' => $decimalAmount,

            'attribution_source' =>
                'original_posting',

            'posted_at' => $postedAt,

            'created_at' => now(),
        ])->save();

        $this->integrity->assertValid($journal);

        $this->sealing->seal(
            $journal,
            $officerId
        );

        return $journal->load([
            'entries.account',
            'customerEntries',
            'contributionAttribution',
            'seal',
        ]);
    }
}
