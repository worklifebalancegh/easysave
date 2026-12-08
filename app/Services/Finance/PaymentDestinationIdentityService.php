<?php

namespace App\Services\Finance;

use App\Models\ExternalFinancialAccount;
use App\Models\PaymentDestination;
use App\Support\FinancialAccountIdentity;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PaymentDestinationIdentityService
{
    public function assertAccountMapping(
        ExternalFinancialAccount $account
    ): void {

        $this->requireTransaction();

        $destination = null;

        if ($account->payment_destination_id !== null) {

            $destination = PaymentDestination::query()
                ->lockForUpdate()
                ->findOrFail(
                    $account->payment_destination_id
                );
        }

        $ledgerAccount = $account->ledgerAccount()
            ->lockForUpdate()
            ->firstOrFail();

        abort_unless(
            $ledgerAccount->type === 'asset'
            && $ledgerAccount->currency === $account->currency,
            422,
            'Invalid external financial ledger mapping.'
        );

        if ($destination !== null) {

            $this->assertDestinationIdentity(
                $account,
                $destination
            );
        }
    }

    public function assertDestinationIdentity(
        ExternalFinancialAccount $account,
        PaymentDestination $destination
    ): void {

        $this->requireTransaction();

        abort_unless(
            $account->account_type === 'mobile_money'
            && $account->payment_destination_id !== null
            && (int) $account->payment_destination_id
                === (int) $destination->id,
            422,
            'Invalid payment destination mapping.'
        );

        abort_unless(
            $destination->verification_status === 'verified'
            && $destination->verified_at !== null
            && $destination->verified_by !== null
            && $destination->created_by !== null
            && (int) $destination->created_by
                !== (int) $destination->verified_by,
            422,
            'Payment destination is not independently verified.'
        );

        abort_unless(
            $destination->currency === $account->currency,
            422,
            'Payment destination currency mismatch.'
        );

        // abort_unless(
        //     $destination->ledger_account_id !== null
        //     && (int) $destination->ledger_account_id
        //         === (int) $account->ledger_account_id,
        //     422,
        //     'Payment destination GL mapping mismatch.'
        // );


        abort_unless(
            $destination->ledger_account_id !== null
            && $account->ledger_account_id !== null
            && (int) $destination->ledger_account_id
                === (int) $account->ledger_account_id,
            422,
            'Payment destination GL mapping mismatch.'
        );


        abort_unless(
            $destination->currency === $account->currency
            && $destination->ledger_account_id !== null
            && (int) $destination->ledger_account_id
                === (int) $account->ledger_account_id,
            422,
            'Receiving account ledger mapping is invalid.'
        );

        try {

            $destinationProvider =
                FinancialAccountIdentity::normalizeProvider(
                    $destination->provider
                );

            $accountProvider =
                FinancialAccountIdentity::normalizeProvider(
                    $account->provider
                );

            abort_unless(
                $destinationProvider === $accountProvider,
                422,
                'Financial account provider mismatch.'
            );

            abort_unless(
                is_string($destination->phone_number)
                && trim($destination->phone_number) !== '',
                422,
                'Verified wallet identifier is unavailable.'
            );

            $matches = FinancialAccountIdentity::matches(
                storedHash: $account->account_identifier_hash,
                storedProvider: $account->provider,
                identifier: $destination->phone_number,
                type: 'mobile_money'
            );

        } catch (InvalidArgumentException $exception) {

            abort(
                422,
                'Invalid financial account identity.'
            );
        }

        abort_unless(
            $matches,
            422,
            'Payment destination identity does not match the external account.'
        );
    }

    private function requireTransaction(): void
    {
        abort_unless(
            DB::transactionLevel() > 0,
            500,
            'Account mapping validation requires a transaction.'
        );
    }
}
