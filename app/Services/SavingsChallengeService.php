<?php

namespace App\Services;

use App\Models\SavingsChallenge;
use App\Models\SavingsProduct;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use App\Models\SavingsProductAgreement;
use App\Models\SavingsChallengeAcceptance;
use App\Services\SavingsScheduleFingerprint;
use App\Enums\SavingsChallengeStatus as Status;

class SavingsChallengeService
{
    public function __construct(
        private SavingsScheduleService $scheduleService
    ) {}

    public function create(
        User $customer,
        SavingsProduct $product,
        string $amount,
        string $startDate,
        ?string $name = null
    ): SavingsChallenge {
        return DB::transaction(function () use (
            $customer,
            $product,
            $amount,
            $startDate,
            $name
        ) {
            $product = SavingsProduct::query()
                ->lockForUpdate()
                ->findOrFail($product->id);

            if ($product->status !== 'active') {
                throw ValidationException::withMessages([
                    'product' => 'This savings product is not available.',
                ]);
            }

            $customer = User::query()
                ->lockForUpdate()
                ->findOrFail($customer->id);

            if (
                !$customer->hasRole('customer')
                || $customer->account_status !== 'approved'
                || $customer->customerProfile?->kyc_status !== 'verified'
            ) {
                throw ValidationException::withMessages([
                    'account' => 'Your account must be approved and identity verified before enrolling.',
                ]);
            }

            $result = $this->scheduleService->generate(
                $product,
                $amount,
                $startDate
            );

            $challenge = new SavingsChallenge();

            $challenge->forceFill([
                'user_id' => $customer->id,
                'savings_product_id' => $product->id,
                'challenge_code' => 'ESG-' . strtoupper(
                    Str::random(16)
                ),
                'name' => $name ?: $product->name,
                'product_snapshot' => [
                    'code' => $product->code,
                    'name' => $product->name,
                    'version' => $product->version,
                    'frequency' => $product->frequency,
                    'amount_rule' => $product->amount_rule,
                    'start_rule' => $product->start_rule,
                    'periods' => $product->periods,
                    'minimum_amount' => $product->minimum_amount,
                    'maximum_amount' => $product->maximum_amount,
                ],
                'base_amount' => $amount,
                'target_amount' => $result['target_amount'],
                'total_contributed' => '0.00',
                'start_date' => $result['start_date'],
                'end_date' => $result['end_date'],
                'status' => 'pending',
            ])->save();

            foreach (array_chunk($result['schedules'], 100) as $chunk) {
                $challenge->schedules()->createMany($chunk);
            }

            return $challenge;
        }, 3);
    }



    public function createWithAcceptance(
        User $customer,
        SavingsProduct $product,
        array $preview,
        ?string $ipAddress,
        ?string $userAgent
    ): SavingsChallenge {
        return DB::transaction(function () use (
            $customer, $product, $preview,
            $ipAddress, $userAgent
        ) {
            $product = SavingsProduct::query()
                ->lockForUpdate()
                ->findOrFail($product->id);

            abort_unless(
                $product->status === 'active'
                && $product->version === $preview['product_version'],
                409,
                'The product has changed. Generate a new preview.'
            );

            $customer = User::query()
                ->lockForUpdate()
                ->findOrFail($customer->id);

            abort_unless(
                $customer->hasRole('customer')
                && $customer->account_status === 'approved'
                && $customer->customerProfile?->kyc_status === 'verified',
                403
            );

            $agreement = SavingsProductAgreement::query()
                ->where('savings_product_id', $product->id)
                ->where('status', 'published')
                ->orderByDesc('version')
                ->firstOrFail();

            abort_unless(
                $agreement->id === $preview['agreement_id'],
                409,
                'The agreement has changed. Generate a new preview.'
            );


            abort_unless(
                isset($preview['agreement_hash'])
                && hash_equals(
                    (string) $agreement->content_hash,
                    (string) $preview['agreement_hash']
                ),
                409,
                'The savings agreement has changed. '
                . 'Please generate a new preview.'
            );

            if (
                $preview['start_date']
                    < now('Africa/Accra')->toDateString()
            ) {

                throw ValidationException::withMessages([
                    'start_date' =>
                        'The selected start date has passed.',
                ]);
            }


            $result = $this->scheduleService->generate(
                $product,
                $preview['amount'],
                $preview['start_date']
            );

            $hash = app(SavingsScheduleFingerprint::class)
                ->fromGenerated($result['schedules']);

            abort_unless(
                hash_equals($preview['schedule_hash'], $hash),
                409,
                'The contribution schedule has changed.'
            );

            $challenge = new SavingsChallenge();

            $challenge->forceFill([
                'user_id' => $customer->id,
                'savings_product_id' => $product->id,
                'challenge_code' => 'ESG-' . strtoupper(
                    \Illuminate\Support\Str::random(20)
                ),
                'name' => $preview['name'] ?: $product->name,
                'product_snapshot' => [
                    'code' => $product->code,
                    'name' => $product->name,
                    'version' => $product->version,
                    'frequency' => $product->frequency,
                    'amount_rule' => $product->amount_rule,
                    'start_rule' => $product->start_rule,
                    'periods' => $product->periods,
                    'minimum_amount' => $product->minimum_amount,
                    'maximum_amount' => $product->maximum_amount,
                ],
                'base_amount' => $preview['amount'],
                'target_amount' => $result['target_amount'],
                'total_contributed' => '0.00',
                'start_date' => $result['start_date'],
                'end_date' => $result['end_date'],
                // 'status' => 'pending',
                'status' => Status::Pending,
                'schedule_hash' => $hash,
            ])->save();

            foreach (array_chunk($result['schedules'], 100) as $rows) {
                $challenge->schedules()->createMany($rows);
            }

            $acceptance = new SavingsChallengeAcceptance();

            $acceptance->forceFill([
                'savings_challenge_id' => $challenge->id,
                'savings_product_agreement_id' => $agreement->id,
                'user_id' => $customer->id,
                'agreement_hash' => $agreement->content_hash,
                'schedule_hash' => $hash,
                'accepted_at' => now(),
                'ip_address' => $ipAddress,
                'user_agent' => substr($userAgent ?? '', 0, 1000),
            ])->save();

            return $challenge;
        }, 3);
    }


}
