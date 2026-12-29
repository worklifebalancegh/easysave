<?php

namespace App\Models;

use App\Enums\PayoutDisbursementStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class PayoutDisbursement extends Model
{
    protected $guarded = ['*'];

    protected $hidden = [

        'source_account_snapshot',

        'destination_account_snapshot',

        'evidence_path',

        'evidence_sha256',

        'verification_notes',

        'exception_reason',

    ];

    protected function casts(): array
    {
        return [

            'status' =>
                PayoutDisbursementStatus::class,

            'amount' => 'decimal:2',

            'active_slot' => 'integer',

            'source_account_snapshot' =>
                'encrypted:array',

            'destination_account_snapshot' =>
                'encrypted:array',

            'prepared_at' => 'immutable_datetime',

            'transferred_at' => 'immutable_datetime',

            'recorded_at' => 'immutable_datetime',

            'verified_at' => 'immutable_datetime',

            'settled_at' => 'immutable_datetime',

        ];
    }

    public function payout(): BelongsTo
    {
        return $this->belongsTo(
            SavingsPayoutRequest::class,
            'savings_payout_request_id'
        );
    }

    public function sourceAccount(): BelongsTo
    {
        return $this->belongsTo(
            ExternalFinancialAccount::class,
            'source_account_id'
        );
    }

    public function sourceLedgerAccount(): BelongsTo
    {
        return $this->belongsTo(
            LedgerAccount::class,
            'source_ledger_account_id'
        );
    }

    public function preparingOfficer(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'prepared_by'
        );
    }

    public function recordingOfficer(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'recorded_by'
        );
    }

    public function verifyingOfficer(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'verified_by'
        );
    }

    public function scopeBlocking(
        Builder $query
    ): Builder {

        return $query->where('active_slot', 1);
    }

    protected static function booted(): void
    {
        static::creating(function (self $disbursement) {

            if (
                $disbursement->status !==
                    PayoutDisbursementStatus::Prepared
                || $disbursement->active_slot !== 1
            ) {

                throw new LogicException(
                    'New disbursements must be prepared with an active slot.'
                );
            }

        });

        static::updating(function (self $disbursement) {

            $immutableFields = [

                'reference',

                'savings_payout_request_id',

                'source_account_id',

                'source_ledger_account_id',

                'source_account_snapshot',

                'destination_account_snapshot',

                'currency',

                'amount',

                'method',

                'prepared_by',

                'prepared_at',

            ];

            if ($disbursement->isDirty($immutableFields)) {

                throw new LogicException(
                    'Disbursement financial identity cannot be modified.'
                );
            }

            $previousStatus =
                $disbursement->getOriginal('status');

            if (
                !$previousStatus instanceof
                    PayoutDisbursementStatus
            ) {

                $previousStatus =
                    PayoutDisbursementStatus::from(
                        $previousStatus
                    );
            }

            if ($previousStatus->isTerminal()) {

                throw new LogicException(
                    'Terminal disbursements cannot be modified.'
                );
            }

            if (
                $disbursement->isDirty('status')
                && !$previousStatus->canTransitionTo(
                    $disbursement->status
                )
            ) {

                throw new LogicException(
                    'Invalid disbursement status transition.'
                );
            }

            $expectedSlot =
                $disbursement->status->releasesActiveSlot()
                    ? null
                    : 1;

            if ($disbursement->active_slot !== $expectedSlot) {

                throw new LogicException(
                    'Invalid disbursement active slot.'
                );
            }

            /*
             * Once recorded, outgoing transfer evidence
             * must not be overwritten.
             */

            if ($disbursement->getOriginal('recorded_at')) {

                if ($disbursement->isDirty([

                    'external_reference',

                    'evidence_path',

                    'evidence_sha256',

                    'transferred_at',

                    'recorded_by',

                    'recorded_at',

                ])) {

                    throw new LogicException(
                        'Recorded transfer evidence is immutable.'
                    );
                }
            }

            if (
                $disbursement->status ===
                PayoutDisbursementStatus::Settled
            ) {

                if (
                    !$disbursement->recorded_by
                    || !$disbursement->recorded_at
                    || !$disbursement->external_reference
                    || !$disbursement->evidence_sha256
                    || !$disbursement->verified_by
                    || !$disbursement->verified_at
                    || !$disbursement->settled_at
                    || (int) $disbursement->recorded_by ===
                        (int) $disbursement->verified_by
                    || (int) $disbursement->prepared_by ===
                        (int) $disbursement->verified_by
                ) {

                    throw new LogicException(
                        'Independent settlement evidence is required.'
                    );
                }
            }

        });

        static::deleting(function () {

            throw new LogicException(
                'Payout disbursements cannot be deleted.'
            );

        });
    }
}
