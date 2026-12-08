<?php

namespace App\Services\Finance;

use App\Models\ContributionAccountAttribution;
use App\Models\ExternalFinancialAccount;
use App\Models\LedgerAccount;
use App\Models\LedgerTransaction;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ExternalLedgerAccountResolver
{
    public function __construct(
        private readonly PaymentDestinationIdentityService $identity
    ) {}

    public function resolveExternalAccount(
        Payment $payment
    ): ExternalFinancialAccount {

        abort_unless(
            DB::transactionLevel() > 0,
            500,
            'Financial account resolution requires a transaction.'
        );

        abort_unless(
            $payment->payment_destination_id !== null,
            422,
            'Payment has no receiving destination.'
        );

        $account = ExternalFinancialAccount::query()
            ->where(
                'payment_destination_id',
                $payment->payment_destination_id
            )
            ->lockForUpdate()
            ->first();

        abort_unless(
            $account !== null,
            422,
            'Receiving external account is not configured.'
        );

        abort_unless(
            $account->status === 'active'
            && $account->verified_at !== null
            && $account->verified_by !== null
            && $account->created_by !== null
            && (int) $account->verified_by
                !== (int) $account->created_by,
            422,
            'Receiving account is not independently verified and active.'
        );

        abort_unless(
            $account->currency === $payment->currency
            && $account->currency === 'GHS'
            && $account->account_type === 'mobile_money',
            422,
            'Receiving account is incompatible with this payment.'
        );

        $this->identity->assertAccountMapping($account);

        return $account;
    }

    public function resolveContributionAccount(
        Payment $payment
    ): LedgerAccount {

        $account = $this->resolveExternalAccount(
            $payment
        );

        return $account->ledgerAccount()
            ->lockForUpdate()
            ->firstOrFail();
    }

    public function resolveHistoricalContributionAccount(
        LedgerTransaction $journal
    ): LedgerAccount {

        $attribution =
            ContributionAccountAttribution::query()
                ->where(
                    'ledger_transaction_id',
                    $journal->id
                )
                ->first();

        if (!$attribution) {

            throw new RuntimeException(
                'Historical contribution account attribution is missing.'
            );
        }

        if (
            (int) $attribution->payment_id
                !== (int) $journal->payment_id
        ) {

            throw new RuntimeException(
                'Historical contribution attribution mismatch.'
            );
        }

        $account = $attribution->ledgerAccount;

        if (
            !$account
            || $account->type !== 'asset'
            || $account->currency !== $attribution->currency
            || $account->code !== $attribution->ledger_account_code
        ) {

            throw new RuntimeException(
                'Historical ledger account classification mismatch.'
            );
        }

        return $account;
    }
}
