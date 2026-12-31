<?php

namespace App\Services;

use App\Models\AdminAuditLog;
use App\Models\ExternalFinancialAccount;
use App\Models\Payment;
use App\Models\PaymentDestination;
use App\Models\SavingsChallenge;
use App\Models\User;
use App\Support\StaffAccess;
use Illuminate\Http\Request;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ManualPaymentSubmissionService
{
    public function assertRecorder(User $actor): void
    {
        abort_unless(
            (StaffAccess::isOwner($actor) || StaffAccess::isOperator($actor))
            && $actor->is_active && $actor->hasVerifiedEmail()
            && !$actor->must_change_password
            && $actor->can('payments.record') && $actor->can('payments.view'),
            403
        );
    }

    // Use the same customer account/KYC prerequisites as customer submission.
    // Lock when creating a claim so customer suspension and claim creation serialize.
    public function assertCustomer(SavingsChallenge $challenge, bool $lock = true): User
    {
        $customerQuery = User::query();
        $customer = ($lock ? $customerQuery->lockForUpdate() : $customerQuery)
            ->findOrFail($challenge->user_id);
        $profileQuery = $customer->customerProfile();
        $profile = ($lock ? $profileQuery->lockForUpdate() : $profileQuery)->first();
        abort_unless(
            $customer->hasRole('customer') && !$customer->hasAnyRole(['admin', 'staff'])
            && $customer->is_active && $customer->hasVerifiedEmail()
            && $customer->account_status === 'approved'
            && $profile?->kyc_status === 'verified',
            422, 'This customer is not eligible to submit contributions.'
        );
        return $customer;
    }

    public function submit(
        Request $request,
        SavingsChallenge $challenge,
        bool $onBehalf = false
    ): Payment {
        $actor = $request->user();
        abort_unless($actor, 403);
        if ($onBehalf) {
            $this->assertRecorder($actor);
        } else {
            $this->assertChallengeOwnership($request, $challenge);
        }

        $data = $request->validate([
            ...($onBehalf ? ['confirmed_on_behalf' => ['accepted']] : []),
            'payment_destination_id' => [
                'required',
                'integer',
                Rule::exists('payment_destinations', 'id'),
            ],

            'amount' => [
                'required',
                'string',
                'regex:/^\d{1,13}(?:\.\d{1,2})?$/D',
            ],

            'sender_phone' => [
                'required',
                'string',
                'max:20',
            ],

            'transaction_reference' => [
                'required',
                'string',
                'min:5',
                'max:120',
            ],

            'customer_paid_at' => [
                'nullable',
                'date_format:Y-m-d\TH:i',
            ],

            'customer_note' => [
                'nullable',
                'string',
                'max:1000',
            ],
        ]);

        $amount = bcadd($data['amount'], '0', 2);

        if (bccomp($amount, '0', 2) <= 0) {

            throw ValidationException::withMessages([
                'amount' => 'Enter a valid contribution amount.',
            ]);
        }

        $senderPhone = $this->normalizePhone(
            $data['sender_phone']
        );

        $reference = strtoupper(
            trim($data['transaction_reference'])
        );

        if (strlen($reference) < 5) {

            throw ValidationException::withMessages([
                'transaction_reference' =>
                    'Enter a valid transaction reference.',
            ]);
        }

        $paidAt = !empty($data['customer_paid_at'])
            ? \Carbon\CarbonImmutable::createFromFormat(
                'Y-m-d\TH:i',
                $data['customer_paid_at'],
                'Africa/Accra'
            )->utc()
            : null;

        if ($paidAt && $paidAt->isFuture()) {

            throw ValidationException::withMessages([
                'customer_paid_at' =>
                    'The payment date cannot be in the future.',
            ]);
        }

        try {
            $payment = DB::transaction(function () use (
                $request,
                $actor,
                $onBehalf,
                $challenge,
                $data,
                $amount,
                $senderPhone,
                $reference,
                $paidAt
            ) {

                $challenge = SavingsChallenge::query()
                    ->lockForUpdate()
                    ->findOrFail($challenge->id);

                if ($onBehalf) {
                    $lockedActor = User::query()->lockForUpdate()->findOrFail($actor->id);
                    $this->assertRecorder($lockedActor);
                    $this->assertCustomer($challenge);
                } else {
                    $this->assertChallengeOwnership($request, $challenge);
                }

                $this->assertChallengeEligibility(
                    $challenge
                );

                $externalAccount = ExternalFinancialAccount::query()
                    ->where(
                        'payment_destination_id',
                        $data['payment_destination_id']
                    )
                    ->lockForUpdate()
                    ->first();

                $destination = PaymentDestination::query()
                    ->lockForUpdate()
                    ->findOrFail(
                        $data['payment_destination_id']
                    );

                $destinationAvailable =
                    $destination->is_active
                    && $destination->verification_status === 'verified'
                    && $destination->verified_at !== null
                    && $destination->currency === 'GHS'
                    && $externalAccount !== null
                    && $externalAccount->status === 'active'
                    && $externalAccount->account_type === 'mobile_money'
                    && $externalAccount->currency === 'GHS'
                    && $externalAccount->verified_at !== null;

                if (!$destinationAvailable) {

                    throw ValidationException::withMessages([
                        'payment_destination_id' =>
                            'This receiving account is no longer available. '
                            . 'If you have already transferred money, '
                            . 'contact customer support before paying again.',
                    ]);
                }

                $duplicate = Payment::query()
                    ->where(
                        'payment_destination_id',
                        $destination->id
                    )
                    ->whereRaw(
                        'UPPER(TRIM(transaction_reference)) = ?',
                        [$reference]
                    )
                    ->exists();

                if ($duplicate) {

                    throw ValidationException::withMessages([
                        'transaction_reference' =>
                            'This transaction reference cannot be submitted. '
                            . 'Please check your payment history or contact support.',
                    ]);
                }

                $contribution = $this->contributionSummary(
                    $challenge
                );

                if (bccomp(
                    $amount,
                    $contribution['available_to_submit'],
                    2
                ) > 0) {

                    throw ValidationException::withMessages([
                        'amount' =>
                            'The amount exceeds your remaining contribution '
                            . 'limit after accounting for pending payments. '
                            . 'If you have already transferred money, '
                            . 'please contact support.',
                    ]);
                }

                $payment = new Payment();

                $payment->forceFill([
                    'user_id' => $challenge->user_id,
                    'recorded_by_staff_id' => $onBehalf ? $actor->id : null,

                    'savings_challenge_id' =>
                        $challenge->id,

                    'payment_destination_id' =>
                        $destination->id,

                    'payment_code' =>
                        'PAY-' . strtoupper(Str::random(20)),

                    'method' => 'manual_momo',

                    'amount' => $amount,

                    'currency' => 'GHS',

                    'provider' => $destination->provider,

                    'sender_phone' => $senderPhone,

                    'transaction_reference' => $reference,

                    'customer_paid_at' => $paidAt,

                    'customer_note' =>
                        $data['customer_note'] ?? null,

                    'status' => 'pending',

                    'submitted_at' => now(),

                ])->save();

                if ($onBehalf) {
                    AdminAuditLog::create([
                        'actor_id' => $actor->id,
                        'subject_user_id' => $challenge->user_id,
                        'action' => 'payment.recorded_on_behalf',
                        'entity_type' => 'payment',
                        'entity_id' => $payment->id,
                        'old_values' => [],
                        'new_values' => [
                            'payment_code' => $payment->payment_code,
                            'savings_challenge_id' => $challenge->id,
                            'payment_destination_id' => $destination->id,
                            'amount' => $amount,
                            'currency' => 'GHS',
                            'status' => 'pending',
                        ],
                        'ip_address' => $request->ip(),
                        'user_agent' => $request->userAgent(),
                    ]);
                }
                return $payment;

            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            if (Payment::query()->where('payment_destination_id', $data['payment_destination_id'])
                ->whereRaw('UPPER(TRIM(transaction_reference)) = ?', [$reference])->exists()) {
                throw ValidationException::withMessages([
                    'transaction_reference' => 'This transaction reference has already been submitted.',
                ]);
            }
            throw $exception;
        }

        return $payment;
    }

    public function contributionSummary(
        SavingsChallenge $challenge
    ): array {

        $today = now('Africa/Accra')->toDateString();

        $target = (string) $challenge->target_amount;

        $contributed = (string) $challenge->total_contributed;

        $remaining = $this->positiveDifference(
            $target,
            $contributed
        );

        $pendingAmount = (string) Payment::query()
            ->where('savings_challenge_id', $challenge->id)
            ->where('user_id', $challenge->user_id)
            ->where('currency', 'GHS')
            ->where('status', 'pending')
            ->sum('amount');

        $available = $this->positiveDifference(
            $remaining,
            $pendingAmount
        );

        $outstandingSchedules = $challenge->schedules()
            ->whereColumn(
                'paid_amount',
                '<',
                'expected_amount'
            );

        $nextSchedule = (clone $outstandingSchedules)
            ->orderBy('due_date')
            ->orderBy('period_number')
            ->first();

        $nextAmount = $nextSchedule
            ? $this->positiveDifference(
                (string) $nextSchedule->expected_amount,
                (string) $nextSchedule->paid_amount
            )
            : '0.00';

        $overdueAmount = (string) (clone $outstandingSchedules)
            ->where('due_date', '<', $today)
            ->selectRaw(
                'COALESCE(SUM(expected_amount - paid_amount), 0) AS total'
            )
            ->value('total');

        return [
            'target' => $target,

            'contributed' => $contributed,

            'remaining' => $remaining,

            'pending_amount' =>
                bcadd($pendingAmount, '0', 2),

            'available_to_submit' => $available,

            'next_amount' => $nextAmount,

            'next_due_date' => $nextSchedule?->due_date,

            'overdue_amount' =>
                bcadd($overdueAmount, '0', 2),
        ];
    }

    private function positiveDifference(
        string $amount,
        string $deduction
    ): string {

        $difference = bcsub(
            $amount,
            $deduction,
            2
        );

        return bccomp($difference, '0', 2) > 0
            ? $difference
            : '0.00';
    }

    private function assertChallengeOwnership(
        Request $request,
        SavingsChallenge $challenge
    ): void {

        abort_unless(
            (int) $challenge->user_id
                === (int) $request->user()->id,
            404
        );
    }

    public function assertChallengeEligibility(
        SavingsChallenge $challenge
    ): void {

        abort_unless(
            $challenge->status->canSubmitPayment(),
            403,
            'This challenge is not accepting contributions.'
        );
    }

    private function normalizePhone(
        string $phone
    ): string {

        $phone = preg_replace(
            '/[\s\-()]+/',
            '',
            trim($phone)
        );

        if (preg_match('/^0\d{9}$/D', $phone)) {

            $phone = '233' . substr($phone, 1);

        } elseif (str_starts_with($phone, '+233')) {

            $phone = substr($phone, 1);
        }

        if (!preg_match('/^233\d{9}$/D', $phone)) {

            throw ValidationException::withMessages([
                'sender_phone' =>
                    'Enter a valid Ghana Mobile Money number.',
            ]);
        }

        return $phone;
    }
}
