<?php

namespace App\Services\Finance;

use App\Models\ExternalFinancialAccount;
use App\Models\ExternalFinancialAccountReview;
use App\Models\LedgerAccount;
use App\Models\PaymentDestination;
use App\Models\User;
use App\Support\FinancialAccountIdentity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use App\Models\PaymentDestinationChange;

class ExternalFinancialAccountService
{
    public function __construct(
        private readonly PaymentDestinationIdentityService $identity,
        private readonly FinancialAuditService $audit,
        private readonly FinancialOperationLock $operationLock
    ) {}

    // public function register(
    //     array $data,
    //     User $officer
    // ): ExternalFinancialAccount {
    //
    //     abort_unless(
    //         $officer->can('finance.external-accounts.create'),
    //         403
    //     );
    //
    //     $type = $data['account_type'];
    //
    //     $destinationId =
    //         $data['payment_destination_id'] ?? null;
    //
    //     $name = trim($data['account_name']);
    //
    //     abort_unless(
    //         $name !== ''
    //         && mb_strlen($name) <= 255,
    //         422,
    //         'A valid account name is required.'
    //     );
    //
    //     abort_unless(
    //         in_array($type, ['mobile_money', 'bank'], true),
    //         422,
    //         'Invalid external account type.'
    //     );
    //
    //     abort_if(
    //         $type === 'bank'
    //         && $destinationId !== null,
    //         422,
    //         'Bank accounts cannot use a Mobile Money destination.'
    //     );
    //
    //     try {
    //
    //         $provider =
    //             FinancialAccountIdentity::normalizeProvider(
    //                 $data['provider']
    //             );
    //
    //         $identifier =
    //             FinancialAccountIdentity::normalizeIdentifier(
    //                 $data['account_identifier'],
    //                 $type
    //             );
    //
    //         $hash = FinancialAccountIdentity::hash(
    //             $provider,
    //             $identifier,
    //             $type
    //         );
    //
    //     } catch (InvalidArgumentException $exception) {
    //
    //         throw ValidationException::withMessages([
    //             'account_identifier' =>
    //                 'Invalid financial account identity.',
    //         ]);
    //     }
    //
    //     return DB::transaction(function () use (
    //         $data,
    //         $officer,
    //         $type,
    //         $provider,
    //         $identifier,
    //         $hash,
    //         $destinationId,
    //         $name
    //     ) {
    //
    //         $this->operationLock->acquire(
    //             'external_account_registration'
    //         );
    //
    //         $this->assertUniqueIdentity(
    //             $provider,
    //             $identifier,
    //             $type
    //         );
    //
    //
    //       $destination = null;
    //
    //       if ($destinationId !== null) {
    //
    //           $destination = PaymentDestination::query()
    //               ->lockForUpdate()
    //               ->findOrFail($destinationId);
    //
    //           abort_unless(
    //               $data['account_type'] === 'mobile_money',
    //               422,
    //               'Only Mobile Money accounts can be linked to receiving accounts.'
    //           );
    //
    //           abort_unless(
    //               $destination->verification_status === 'verified'
    //               && $destination->verified_at !== null
    //               && $destination->verified_by !== null
    //               && $destination->created_by !== null
    //               && (int) $destination->created_by
    //                   !== (int) $destination->verified_by,
    //               422,
    //               'The receiving account must be independently verified first.'
    //           );
    //
    //           abort_unless(
    //               $destination->currency === 'GHS',
    //               422,
    //               'Invalid receiving account currency.'
    //           );
    //
    //           abort_if(
    //               $destination->is_active,
    //               422,
    //               'Deactivate the receiving account before configuring its financial mapping.'
    //           );
    //
    //           abort_if(
    //               ExternalFinancialAccount::query()
    //                   ->where('payment_destination_id', $destination->id)
    //                   ->exists(),
    //               422,
    //               'This receiving account already has an external financial account.'
    //           );
    //
    //           abort_if(
    //               $destination->ledger_account_id !== null
    //               && (int) $destination->ledger_account_id
    //                   !== (int) $ledgerAccount->id,
    //               422,
    //               'The receiving account already has a different ledger mapping.'
    //           );
    //
    //           abort_unless(
    //               FinancialAccountIdentity::normalizeProvider(
    //                   $destination->provider
    //               ) === FinancialAccountIdentity::normalizeProvider(
    //                   $data['provider']
    //               ),
    //               422,
    //               'The selected provider does not match the receiving account.'
    //           );
    //
    //           abort_unless(
    //               FinancialAccountIdentity::normalizeIdentifier(
    //                   $destination->phone_number,
    //                   'mobile_money'
    //               ) === FinancialAccountIdentity::normalizeIdentifier(
    //                   $data['account_identifier'],
    //                   'mobile_money'
    //               ),
    //               422,
    //               'The account number does not match the verified receiving account.'
    //           );
    //       }
    //
    //
    //         $ledgerAccount = LedgerAccount::query()
    //             ->lockForUpdate()
    //             ->findOrFail($data['ledger_account_id']);
    //
    //         abort_unless(
    //             $ledgerAccount->type === 'asset'
    //             && $ledgerAccount->currency === 'GHS',
    //             422,
    //             'External account requires a GHS asset account.'
    //         );
    //
    //         abort_if(
    //             ExternalFinancialAccount::query()
    //                 ->where(
    //                     'ledger_account_id',
    //                     $ledgerAccount->id
    //                 )
    //                 ->exists(),
    //             422,
    //             'Ledger account is already mapped to an external account.'
    //         );
    //
    //         $account = new ExternalFinancialAccount();
    //
    //         $account->forceFill([
    //             'ledger_account_id' =>
    //                 $ledgerAccount->id,
    //
    //             'payment_destination_id' =>
    //                 $destination?->id,
    //
    //             'account_code' =>
    //                 'EXT-' . Str::ulid(),
    //
    //             'account_name' =>
    //                 $name,
    //
    //             'account_type' =>
    //                 $type,
    //
    //             'provider' =>
    //                 $provider,
    //
    //             'account_identifier_masked' =>
    //                 FinancialAccountIdentity::mask(
    //                     $identifier,
    //                     $type
    //                 ),
    //
    //             'account_identifier_hash' =>
    //                 $hash,
    //
    //             'currency' => 'GHS',
    //
    //             'status' => 'pending',
    //
    //             'created_by' => $officer->id,
    //
    //             'verified_by' => null,
    //
    //             'verified_at' => null,
    //         ]);
    //
    //         if ($destination !== null) {
    //
    //             $this->identity->assertDestinationIdentity(
    //                 $account,
    //                 $destination
    //             );
    //         }
    //
    //         $account->save();
    //
    //
    //         if (
    //             $destination !== null
    //             && $destination->ledger_account_id === null
    //         ) {
    //
    //             $destination->forceFill([
    //                 'ledger_account_id' => $ledgerAccount->id,
    //             ])->save();
    //
    //             $change = new PaymentDestinationChange();
    //
    //             $change->forceFill([
    //                 'payment_destination_id' => $destination->id,
    //
    //                 'changed_by' => $officer->id,
    //
    //                 'action' => 'ledger_account_linked',
    //
    //                 'old_values' => [
    //                     'ledger_account_id' => null,
    //                 ],
    //
    //                 'new_values' => [
    //                     'ledger_account_id' => $ledgerAccount->id,
    //
    //                     'external_financial_account_id' => $account->id,
    //                 ],
    //
    //                 'reason' => 'Financial account registration.',
    //             ])->save();
    //         }
    //
    //
    //         $this->audit->record(
    //             actor: $officer,
    //             action: 'external_account.registered',
    //             subjectType: 'external_financial_account',
    //             subjectId: $account->id,
    //             metadata: [
    //                 'account_code' =>
    //                     $account->account_code,
    //
    //                 'account_type' =>
    //                     $account->account_type,
    //
    //                 'provider' =>
    //                     $account->provider,
    //
    //                 'ledger_account_id' =>
    //                     $account->ledger_account_id,
    //
    //                 'payment_destination_id' =>
    //                     $account->payment_destination_id,
    //
    //                 'status' => 'pending',
    //             ]
    //         );
    //
    //         return $account;
    //
    //     }, 3);
    // }

    public function register(
        array $data,
        User $officer
    ): ExternalFinancialAccount {

        abort_unless(
            $officer->can('finance.external-accounts.create'),
            403
        );

        $type = $data['account_type'];

        $destinationId =
            $data['payment_destination_id'] ?? null;

        $name = trim($data['account_name']);

        abort_unless(
            $name !== ''
            && mb_strlen($name) <= 255,
            422,
            'A valid account name is required.'
        );

        abort_unless(
            in_array($type, ['mobile_money', 'bank'], true),
            422,
            'Invalid external account type.'
        );

        abort_if(
            $type === 'bank'
            && $destinationId !== null,
            422,
            'Bank accounts cannot use a Mobile Money destination.'
        );

        try {

            $provider =
                FinancialAccountIdentity::normalizeProvider(
                    $data['provider']
                );

            $identifier =
                FinancialAccountIdentity::normalizeIdentifier(
                    $data['account_identifier'],
                    $type
                );

            $hash = FinancialAccountIdentity::hash(
                $provider,
                $identifier,
                $type
            );

        } catch (InvalidArgumentException $exception) {

            throw ValidationException::withMessages([
                'account_identifier' =>
                    'Invalid financial account identity.',
            ]);
        }

        return DB::transaction(function () use (
            $data,
            $officer,
            $type,
            $provider,
            $identifier,
            $hash,
            $destinationId,
            $name
        ) {

            $this->operationLock->acquire(
                'external_account_registration'
            );

            $this->assertUniqueIdentity(
                $provider,
                $identifier,
                $type
            );

            $ledgerAccount = LedgerAccount::query()
                ->lockForUpdate()
                ->findOrFail($data['ledger_account_id']);

            abort_unless(
                $ledgerAccount->type === 'asset'
                && $ledgerAccount->currency === 'GHS',
                422,
                'External account requires a GHS asset account.'
            );

            abort_if(
                ExternalFinancialAccount::query()
                    ->where(
                        'ledger_account_id',
                        $ledgerAccount->id
                    )
                    ->exists(),
                422,
                'Ledger account is already mapped to an external account.'
            );

            $destination = null;

            if ($destinationId !== null) {

                $destination = PaymentDestination::query()
                    ->lockForUpdate()
                    ->findOrFail($destinationId);

                abort_unless(
                    $type === 'mobile_money',
                    422,
                    'Only Mobile Money accounts can be linked to receiving accounts.'
                );

                abort_unless(
                    $destination->verification_status === 'verified'
                    && $destination->verified_at !== null
                    && $destination->verified_by !== null
                    && $destination->created_by !== null
                    && (int) $destination->created_by
                        !== (int) $destination->verified_by,
                    422,
                    'The receiving account must be independently verified first.'
                );

                abort_unless(
                    $destination->currency === 'GHS',
                    422,
                    'Invalid receiving account currency.'
                );

                abort_if(
                    $destination->is_active,
                    422,
                    'Deactivate the receiving account before configuring its financial mapping.'
                );

                abort_if(
                    ExternalFinancialAccount::query()
                        ->where('payment_destination_id', $destination->id)
                        ->exists(),
                    422,
                    'This receiving account already has an external financial account.'
                );

                abort_if(
                    $destination->ledger_account_id !== null
                    && (int) $destination->ledger_account_id
                        !== (int) $ledgerAccount->id,
                    422,
                    'The receiving account already has a different ledger mapping.'
                );

                abort_unless(
                    FinancialAccountIdentity::normalizeProvider(
                        $destination->provider
                    ) === $provider,
                    422,
                    'The selected provider does not match the receiving account.'
                );

                abort_unless(
                    FinancialAccountIdentity::normalizeIdentifier(
                        $destination->phone_number,
                        'mobile_money'
                    ) === $identifier,
                    422,
                    'The account number does not match the verified receiving account.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Establish Payment Destination Ledger Mapping
            |--------------------------------------------------------------------------
            |
            | The destination must have the correct ledger mapping before
            | the external financial account identity can be validated.
            |
            */

            if ($destinationId !== null) {

                $destination = PaymentDestination::query()
                    ->lockForUpdate()
                    ->findOrFail($destinationId);

                abort_unless(
                    $destination->verification_status === 'verified'
                    && $destination->verified_at !== null
                    && $destination->verified_by !== null
                    && $destination->created_by !== null
                    && (int) $destination->created_by
                        !== (int) $destination->verified_by,
                    422,
                    'Payment destination must be independently verified.'
                );

                abort_if(
                    $destination->is_active,
                    422,
                    'Deactivate the receiving account before financial setup.'
                );

                abort_if(
                    ExternalFinancialAccount::query()
                        ->where('payment_destination_id', $destination->id)
                        ->exists(),
                    422,
                    'Payment destination already has a linked financial account.'
                );

                abort_if(
                    ExternalFinancialAccount::query()
                        ->where('ledger_account_id', $ledgerAccount->id)
                        ->exists(),
                    422,
                    'The selected GL account is already assigned.'
                );

                abort_if(
                    PaymentDestination::query()
                        ->where('ledger_account_id', $ledgerAccount->id)
                        ->where('id', '!=', $destination->id)
                        ->exists(),
                    422,
                    'The selected GL account belongs to another receiving account.'
                );

                // Never overwrite an existing financial mapping.

                abort_if(
                    $destination->ledger_account_id !== null
                    && (int) $destination->ledger_account_id
                        !== (int) $ledgerAccount->id,
                    422,
                    'Payment destination already has a different GL mapping.'
                );

                // Establish the initial mapping.

                if ($destination->ledger_account_id === null) {

                    $destination->forceFill([
                        'ledger_account_id' => $ledgerAccount->id,
                    ])->save();

                    $change = new PaymentDestinationChange();

                    $change->forceFill([
                        'payment_destination_id' => $destination->id,

                        'changed_by' => $officer->id,

                        'action' => 'ledger_account_linked',

                        'old_values' => [
                            'ledger_account_id' => null,
                        ],

                        'new_values' => [
                            'ledger_account_id' => $ledgerAccount->id,
                        ],

                        'reason' =>
                            'Initial external financial account setup.',

                    ])->save();
                }
            }

            $account = new ExternalFinancialAccount();

            $account->forceFill([
                'ledger_account_id' => $ledgerAccount->id,

                'payment_destination_id' => $destinationId,

                'account_code' => 'EXT-' . Str::ulid(),

                'account_name' => trim($data['account_name']),

                'account_type' => $data['account_type'],

                'provider' => $provider,

                'account_identifier_masked' =>
                    str_repeat('*', max(0, strlen($identifier) - 4))
                    . substr($identifier, -4),

                'account_identifier_hash' =>
                    FinancialAccountIdentity::hash(
                        $provider,
                        $identifier,
                        $data['account_type']
                    ),

                'currency' => 'GHS',

                'status' => 'pending',

                'created_by' => $officer->id,
            ]);

            /*
            |--------------------------------------------------------------------------
            | Validate Financial Account Mapping
            |--------------------------------------------------------------------------
            |
            | At this point, the payment destination already has its
            | ledger_account_id assigned.
            |
            */

            app(PaymentDestinationIdentityService::class)
                ->assertAccountMapping($account);

            /*
            |--------------------------------------------------------------------------
            | Save External Financial Account
            |--------------------------------------------------------------------------
            */

            $account->save();

            $this->audit->record(
                actor: $officer,
                action: 'external_account.registered',
                subjectType: 'external_financial_account',
                subjectId: $account->id,
                metadata: [
                    'account_code' =>
                        $account->account_code,

                    'account_type' =>
                        $account->account_type,

                    'provider' =>
                        $account->provider,

                    'ledger_account_id' =>
                        $account->ledger_account_id,

                    'payment_destination_id' =>
                        $account->payment_destination_id,

                    'status' => 'pending',
                ]
            );

            return $account;

        }, 3);
    }



    public function verify(
        ExternalFinancialAccount $account,
        User $verifier,
        string $identifier,
        string $notes
    ): ExternalFinancialAccount {

        abort_unless(
            $verifier->can('finance.external-accounts.verify'),
            403
        );

        $notes = trim($notes);

        abort_unless(
            mb_strlen($notes) >= 20
            && mb_strlen($notes) <= 3000,
            422,
            'Independent verification evidence is required.'
        );

        return DB::transaction(function () use (
            $account,
            $verifier,
            $identifier,
            $notes
        ) {

            $account = ExternalFinancialAccount::query()
                ->lockForUpdate()
                ->findOrFail($account->id);

            abort_unless(
                $account->status === 'pending',
                422,
                'Account is not awaiting verification.'
            );

            abort_if(
                (int) $account->created_by
                    === (int) $verifier->id,
                403,
                'You cannot verify an account you registered.'
            );

            try {

                $matches =
                    FinancialAccountIdentity::matches(
                        storedHash:
                            $account->account_identifier_hash,

                        storedProvider:
                            $account->provider,

                        identifier:
                            $identifier,

                        type:
                            $account->account_type
                    );

            } catch (InvalidArgumentException $exception) {

                throw ValidationException::withMessages([
                    'account_identifier' =>
                        'Invalid account identifier.',
                ]);
            }

            abort_unless(
                $matches,
                422,
                'Independently supplied account identifier does not match.'
            );


            app(PaymentDestinationIdentityService::class)
              ->assertAccountMapping($account);


            $account->forceFill([
                'status' => 'active',

                'verified_by' => $verifier->id,

                'verified_at' => now(),
            ])->save();

            $review = new ExternalFinancialAccountReview();

            $review->forceFill([
                'external_financial_account_id' =>
                    $account->id,

                'reviewed_by' =>
                    $verifier->id,

                'decision' =>
                    'verified',

                'notes' =>
                    $notes,

                'evidence' => [

                    'identifier_confirmed' => true,

                    'ledger_mapping_confirmed' => true,

                    'destination_mapping_confirmed' =>
                        $account->payment_destination_id !== null,

                    'ledger_account_id' =>
                        $account->ledger_account_id,

                    'payment_destination_id' =>
                        $account->payment_destination_id,
                ],

                'created_at' => now(),
            ])->save();

            $this->audit->record(
                actor: $verifier,
                action: 'external_account.verified',
                subjectType: 'external_financial_account',
                subjectId: $account->id,
                metadata: [
                    'previous_status' => 'pending',

                    'new_status' => 'active',

                    'review_id' => $review->id,

                    'created_by' => $account->created_by,

                    'ledger_account_id' =>
                        $account->ledger_account_id,

                    'payment_destination_id' =>
                        $account->payment_destination_id,
                ]
            );

            return $account;

        }, 3);
    }

    private function assertUniqueIdentity(
        string $provider,
        string $identifier,
        string $type
    ): void {

        // External account registration is serialized
        // by the financial operation lock.

        $accounts = ExternalFinancialAccount::query()
            ->select([
                'id',
                'provider',
                'account_type',
                'account_identifier_hash',
            ])
            ->orderBy('id')
            ->cursor();

        foreach ($accounts as $account) {

            $existingProvider =
                FinancialAccountIdentity::normalizeProvider(
                    $account->provider
                );

            if (
                $existingProvider !== $provider
                || $account->account_type !== $type
            ) {
                continue;
            }

            $matches =
                FinancialAccountIdentity::matches(
                    storedHash:
                        $account->account_identifier_hash,

                    storedProvider:
                        $account->provider,

                    identifier:
                        $identifier,

                    type:
                        $type
                );

            if ($matches) {

                throw ValidationException::withMessages([
                    'account_identifier' =>
                        'This financial account is already registered.',
                ]);
            }
        }
    }
}
