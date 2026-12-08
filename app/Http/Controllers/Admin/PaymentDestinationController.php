<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PaymentDestination;
use App\Models\PaymentDestinationChange;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Storage;
use App\Models\ExternalFinancialAccount;
use App\Services\Finance\PaymentDestinationIdentityService;
use App\Services\Finance\FinancialAuditService;
use Illuminate\Validation\ValidationException;


class PaymentDestinationController extends Controller
{
    //
    public function index()
    {
        $destinations = PaymentDestination::query()
            ->with([
                'externalFinancialAccount',
                'ledgerAccount',
            ])
            ->latest()
            ->paginate(20);

        return view('admin.payment-destinations.index', [
            'destinations' => $destinations,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'provider' => [
                'required',
                Rule::in(['mtn', 'telecel', 'at']),
            ],
            'phone_number' => [
                'required',
                'regex:/^0[0-9]{9}$/',
            ],
            'account_name' => [
                'required', 'string', 'max:150',
            ],
            'ownership_evidence' => [
                'required',
                \Illuminate\Validation\Rules\File::types([
                    'pdf', 'jpg', 'jpeg', 'png',
                ])->max('5mb'),
            ],
        ]);

        $file = $request->file('ownership_evidence');

        $path = $file->store(
            'finance/destination-evidence',
            'local'
        );

        try {
            DB::transaction(function () use (
                $data, $request, $path
            ) {
                $destination = new PaymentDestination();

                $destination->forceFill([
                    'name' => $data['name'],
                    'provider' => $data['provider'],
                    'phone_number' => $data['phone_number'],
                    'account_name' => $data['account_name'],
                    'currency' => 'GHS',
                    'is_active' => false,
                    'verification_status' => 'pending',
                    'created_by' => $request->user()->id,
                    'ownership_evidence_path' => $path,
                    'ownership_evidence_sha256' => hash_file(
                        'sha256',
                        Storage::disk('local')->path($path)
                    ),
                ])->save();

                $change = new PaymentDestinationChange();

                $change->forceFill([
                    'payment_destination_id' => $destination->id,
                    'changed_by' => $request->user()->id,
                    'action' => 'created',
                    'new_values' => $destination->only([
                        'name',
                        'provider',
                        'phone_number',
                        'account_name',
                        'verification_status',
                    ]),
                ])->save();
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }


        return back()->with(
            'success',
            'Receiving account created. Verification is required.'
        );
    }



      // public function activate(
      //     Request $request,
      //     PaymentDestination $destination,
      //     PaymentDestinationIdentityService $identity,
      //     FinancialAuditService $audit
      // ) {
      //
      //     DB::transaction(function () use (
      //         $request,
      //         $destination,
      //         $identity,
      //         $audit
      //     ) {
      //
      //         $officer = $request->user();
      //
      //         // External account is locked before its destination.
      //
      //         $account = ExternalFinancialAccount::query()
      //             ->where(
      //                 'payment_destination_id',
      //                 $destination->id
      //             )
      //             ->lockForUpdate()
      //             ->first();
      //
      //         abort_unless(
      //             $account !== null,
      //             422,
      //             'A verified external financial account is required.'
      //         );
      //
      //         $destination = PaymentDestination::query()
      //             ->lockForUpdate()
      //             ->findOrFail($destination->id);
      //
      //         abort_unless(
      //             $account->status === 'active'
      //             && $account->verified_at !== null
      //             && $account->verified_by !== null
      //             && (int) $account->created_by
      //                 !== (int) $account->verified_by,
      //             422,
      //             'External financial account is not independently verified and active.'
      //         );
      //
      //         abort_unless(
      //             $destination->verification_status === 'verified',
      //             409,
      //             'Receiving account must be verified first.'
      //         );
      //
      //         abort_if(
      //             (int) $destination->verified_by
      //                 === (int) $officer->id,
      //             403,
      //             'The verifying officer cannot activate this account.'
      //         );
      //
      //         abort_if(
      //             $destination->is_active,
      //             409,
      //             'Payment destination is already active.'
      //         );
      //
      //         $identity->assertAccountMapping($account);
      //
      //         $destination->forceFill([
      //             'is_active' => true,
      //         ])->save();
      //
      //         $change = new PaymentDestinationChange();
      //
      //         $change->forceFill([
      //             'payment_destination_id' =>
      //                 $destination->id,
      //
      //             'changed_by' =>
      //                 $officer->id,
      //
      //             'action' =>
      //                 'activated',
      //
      //             'old_values' => [
      //                 'is_active' => false,
      //             ],
      //
      //             'new_values' => [
      //                 'is_active' => true,
      //             ],
      //         ])->save();
      //
      //         $audit->record(
      //             actor: $officer,
      //             action: 'payment_destination.activated',
      //             subjectType: 'payment_destination',
      //             subjectId: $destination->id,
      //             metadata: [
      //                 'external_financial_account_id' =>
      //                     $account->id,
      //
      //                 'ledger_account_id' =>
      //                     $account->ledger_account_id,
      //
      //                 'change_id' =>
      //                     $change->id,
      //             ]
      //         );
      //
      //     }, 3);
      //
      //     return back()->with(
      //         'success',
      //         'Receiving account activated.'
      //     );
      // }



    public function activate(
        Request $request,
        PaymentDestination $destination,
        PaymentDestinationIdentityService $identityService
    ) {
        abort_unless(
            $request->user()->can(
                'payment-destinations.activate'
            ),
            403
        );

        DB::transaction(function () use (
            $destination,
            $request,
            $identityService
        ) {

            $externalAccount = ExternalFinancialAccount::query()
                ->where(
                    'payment_destination_id',
                    $destination->id
                )
                ->lockForUpdate()
                ->first();

            $destination = PaymentDestination::query()
                ->lockForUpdate()
                ->findOrFail($destination->id);

            if ($destination->is_active) {
                return;
            }

            if (
                $destination->verification_status !== 'verified'
                || $destination->verified_at === null
                || $destination->verified_by === null
                || $destination->created_by === null
                || (int) $destination->created_by
                    === (int) $destination->verified_by
            ) {

                throw ValidationException::withMessages([
                    'destination' =>
                        'Verify the receiving account ownership '
                        . 'before attempting activation.',
                ]);
            }

            abort_if(
                (int) $destination->verified_by
                    === (int) $request->user()->id,
                403,
                'The verifying officer cannot activate this account.'
            );

            if (!$externalAccount) {

                throw ValidationException::withMessages([
                    'destination' =>
                        'No external financial account is linked '
                        . 'to this receiving account. Go to Finance > '
                        . 'External Accounts and register one.',
                ]);
            }

            if (
                $externalAccount->status !== 'active'
                || $externalAccount->verified_at === null
                || $externalAccount->verified_by === null
                || $externalAccount->created_by === null
                || (int) $externalAccount->created_by
                    === (int) $externalAccount->verified_by
            ) {

                throw ValidationException::withMessages([
                    'destination' =>
                        'The linked external financial account '
                        . 'must be independently verified and active.',
                ]);
            }

            if (
                $externalAccount->account_type !== 'mobile_money'
                || $externalAccount->currency !== 'GHS'
                || $destination->currency !== 'GHS'
            ) {

                throw ValidationException::withMessages([
                    'destination' =>
                        'Invalid external financial account configuration.',
                ]);
            }

            if (
                $destination->ledger_account_id === null
                || (int) $destination->ledger_account_id
                    !== (int) $externalAccount->ledger_account_id
            ) {

                throw ValidationException::withMessages([
                    'destination' =>
                        'The receiving account ledger mapping '
                        . 'is missing or inconsistent. '
                        . 'Contact the finance administrator.',
                ]);
            }

            $identityService->assertAccountMapping(
                $externalAccount
            );

            $destination->forceFill([
                'is_active' => true,
            ])->save();

            $change = new PaymentDestinationChange();

            $change->forceFill([
                'payment_destination_id' => $destination->id,

                'changed_by' => $request->user()->id,

                'action' => 'activated',

                'old_values' => [
                    'is_active' => false,
                ],

                'new_values' => [
                    'is_active' => true,

                    'external_financial_account_id' =>
                        $externalAccount->id,

                    'ledger_account_id' =>
                        $externalAccount->ledger_account_id,
                ],
            ])->save();

        }, 3);

        return back()->with(
            'success',
            'Receiving account activated successfully. '
            . 'It is now available for customer contributions.'
        );
    }



    public function deactivate(
        Request $request,
        PaymentDestination $destination
    ) {
        DB::transaction(function () use ($destination, $request) {
            $destination = PaymentDestination::query()
                ->lockForUpdate()
                ->findOrFail($destination->id);

            abort_unless($destination->is_active, 409);

            $destination->update(['is_active' => false]);

            $change = new PaymentDestinationChange();
            $change->forceFill([
                'payment_destination_id' => $destination->id,
                'changed_by' => $request->user()->id,
                'action' => 'deactivated',
                'old_values' => ['is_active' => true],
                'new_values' => ['is_active' => false],
            ])->save();
        });

        return back()->with('success', 'Receiving account deactivated.');
    }

}
