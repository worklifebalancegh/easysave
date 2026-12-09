<?php

namespace App\Services;

use App\Models\User;
use App\Models\Beneficiary;
use App\Models\BeneficiaryNomination;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BeneficiaryNominationService
{
    public function nominate(
        User $customer,
        array $beneficiaries,
        bool $accepted,
        int $expectedVersion,
        string $declarationVersion
    ): BeneficiaryNomination {

        $data = Validator::make([
            'beneficiaries' => $beneficiaries,
            'accepted' => $accepted,
        ], [
            'accepted' => [
                'required',
                'accepted',
            ],

            'beneficiaries' => [
                'required',
                'array',
                'min:1',
                'max:' . config(
                    'beneficiaries.maximum_beneficiaries'
                ),
            ],

            'beneficiaries.*' => [
                'required',
                'array:full_name,relationship,phone_number,'
                    . 'date_of_birth,residential_address,'
                    . 'allocation_percentage',
            ],

            'beneficiaries.*.full_name' => [
                'required',
                'string',
                'min:2',
                'max:150',
            ],

            'beneficiaries.*.relationship' => [
                'required',
                Rule::in(array_keys(
                    config('beneficiaries.relationships')
                )),
            ],

            'beneficiaries.*.phone_number' => [
                'required',
                'string',
                'regex:/^(?:0|\+233|233)[0-9]{9}$/D',
            ],

            'beneficiaries.*.date_of_birth' => [
                'nullable',
                'date_format:Y-m-d',
                'before_or_equal:' . today('Africa/Accra')
                    ->toDateString(),
            ],

            'beneficiaries.*.residential_address' => [
                'nullable',
                'string',
                'max:500',
            ],

            'beneficiaries.*.allocation_percentage' => [
                'required',
                'integer',
                'min:1',
                'max:100',
            ],

        ])->validate();

        $rows = $data['beneficiaries'];

        $total = collect($rows)
            ->sum(fn ($row) =>
                (int) $row['allocation_percentage']
            );

        if ($total !== 100) {

            throw ValidationException::withMessages([
                'beneficiaries' =>
                    'The total beneficiary allocation '
                    . 'must equal exactly 100%.',
            ]);
        }

        $identities = [];

        foreach ($rows as &$row) {

            $row['full_name'] = trim(
                preg_replace(
                    '/\s+/u',
                    ' ',
                    $row['full_name']
                )
            );

            if (mb_strlen($row['full_name']) < 2) {

                throw ValidationException::withMessages([
                    'beneficiaries' =>
                        'A valid beneficiary name is required.',
                ]);
            }

            $row['phone_number'] = $this->normalizePhone(
                $row['phone_number']
            );

            $identity = mb_strtolower(
                $row['full_name']
            ) . '|' . $row['phone_number'];

            if (isset($identities[$identity])) {

                throw ValidationException::withMessages([
                    'beneficiaries' =>
                        'The same beneficiary cannot '
                        . 'be nominated more than once.',
                ]);
            }

            $identities[$identity] = true;
        }

        unset($row);

        return DB::transaction(function () use (
            $customer,
            $rows,
            $expectedVersion,
            $declarationVersion
        ) {

            $customer = $this->lockEligibleCustomer(
                $customer
            );

            $currentVersion = (int) $customer
                ->beneficiaryNominations()
                ->max('version');

            $this->assertCurrentVersion(
                $currentVersion,
                $expectedVersion
            );

            abort_unless(
                $declarationVersion === config(
                    'beneficiaries.declaration_version'
                ),
                409,
                'The declaration has changed. '
                . 'Reload the page and review it again.'
            );

            $nomination = new BeneficiaryNomination();

            $nomination->forceFill([
                'reference' => (string) Str::uuid(),

                'user_id' => $customer->id,

                'version' => $currentVersion + 1,

                'type' => 'nomination',

                'declaration_version' =>
                    $declarationVersion,

                'declaration_text' => config(
                    'beneficiaries.declaration'
                ),

                'accepted_at' => now(),

            ])->save();

            foreach ($rows as $row) {

                $beneficiary = new Beneficiary();

                $beneficiary->forceFill([
                    'beneficiary_nomination_id' =>
                        $nomination->id,

                    'full_name' => $row['full_name'],

                    'relationship' => $row['relationship'],

                    'phone_number' => $row['phone_number'],

                    'date_of_birth' =>
                        $row['date_of_birth'] ?? null,

                    'residential_address' =>
                        $row['residential_address'] ?? null,

                    'allocation_percentage' =>
                        (int) $row['allocation_percentage'],

                ])->save();
            }

            return $nomination->load('beneficiaries');

        }, 3);
    }

    public function revoke(
        User $customer,
        bool $accepted,
        int $expectedVersion
    ): BeneficiaryNomination {

        Validator::make([
            'accepted' => $accepted,
        ], [
            'accepted' => [
                'required',
                'accepted',
            ],
        ])->validate();

        return DB::transaction(function () use (
            $customer,
            $expectedVersion
        ) {

            $customer = $this->lockEligibleCustomer(
                $customer
            );

            $current = $customer
                ->currentBeneficiaryNomination()
                ->first();

            $this->assertCurrentVersion(
                (int) ($current?->version ?? 0),
                $expectedVersion
            );

            abort_unless(
                $current && !$current->isRevoked(),
                409,
                'There is no current nomination to revoke.'
            );

            $nomination = new BeneficiaryNomination();

            $nomination->forceFill([
                'reference' => (string) Str::uuid(),

                'user_id' => $customer->id,

                'version' => $current->version + 1,

                'type' => 'revocation',

                'declaration_version' => 'revocation-1.0',

                'declaration_text' =>
                    'I confirm that I withdraw my '
                    . 'current beneficiary nomination. '
                    . 'I understand that previous '
                    . 'nomination records will be retained.',

                'accepted_at' => now(),

            ])->save();

            return $nomination;

        }, 3);
    }

    private function lockEligibleCustomer(
        User $customer
    ): User {

        $customer = User::query()
            ->lockForUpdate()
            ->findOrFail($customer->id);

        abort_unless(
            $customer->hasRole('customer')
            && !$customer->hasRole('admin')
            && $customer->is_active
            && $customer->account_status === 'approved',
            403
        );

        $profile = $customer->customerProfile()
            ->lockForUpdate()
            ->firstOrFail();

        abort_unless(
            $profile->kyc_status === 'verified',
            403,
            'Identity verification is required.'
        );

        abort_if(
            $profile->correctionRequests()
                ->where('status', 'pending')
                ->exists(),
            409,
            'Complete your pending profile correction '
            . 'before changing your beneficiaries.'
        );

        return $customer;
    }

    private function assertCurrentVersion(
        int $currentVersion,
        int $expectedVersion
    ): void {

        if ($currentVersion !== $expectedVersion) {

            throw ValidationException::withMessages([
                'beneficiaries' =>
                    'Your nomination has changed since '
                    . 'this page was opened. Reload the '
                    . 'page before making another change.',
            ]);
        }
    }

    private function normalizePhone(
        string $phone
    ): string {

        $phone = ltrim($phone, '+');

        return str_starts_with($phone, '0')
            ? '233' . substr($phone, 1)
            : $phone;
    }
}
