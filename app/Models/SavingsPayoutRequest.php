<?php

namespace App\Models;

use App\Enums\SavingsPayoutStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class SavingsPayoutRequest extends Model
{
    protected $guarded = ['*'];

    protected $hidden = [
        'request_token',
        'payout_account_snapshot',
        'eligibility_snapshot',
        'exception_code',
        'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'status' => SavingsPayoutStatus::class,

            'gross_amount' => 'decimal:2',
            'deduction_amount' => 'decimal:2',
            'net_amount' => 'decimal:2',

            'payout_account_snapshot' => 'encrypted:array',

            'eligibility_snapshot' => 'array',

            'authorized_at' => 'immutable_datetime',
            'requested_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'settled_at' => 'immutable_datetime',

            'assigned_at' => 'immutable_datetime',
            'reviewed_at' => 'immutable_datetime',
            'admin_authorized_at' => 'immutable_datetime',
            'rejected_at' => 'immutable_datetime',
            'review_round' => 'integer',
            'active_slot' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function challenge(): BelongsTo
    {
        return $this->belongsTo(
            SavingsChallenge::class,
            'savings_challenge_id'
        );
    }

    public function payoutAccount(): BelongsTo
    {
        return $this->belongsTo(
            CustomerPayoutAccount::class,
            'customer_payout_account_id'
        );
    }

    public function maturity(): BelongsTo
    {
        return $this->belongsTo(
            SavingsChallengeMaturity::class,
            'savings_challenge_maturity_id'
        );
    }

    public function events(): HasMany
    {
        return $this->hasMany(
            SavingsPayoutEvent::class
        );
    }

    public function scopeBlocking(
        Builder $query
    ): Builder {

        return $query->where('active_slot', 1);
    }

    public function canCustomerCancel(): bool
    {
        return $this->status->canCustomerCancel();
    }

    // protected static function booted(): void
    // {
    //     static::updating(function (self $payout) {
    //
    //         if ($payout->isDirty([
    //             'reference',
    //             'request_token',
    //             'user_id',
    //             'savings_challenge_id',
    //             'customer_payout_account_id',
    //             'savings_challenge_maturity_id',
    //             'type',
    //             'currency',
    //             'gross_amount',
    //             'deduction_amount',
    //             'net_amount',
    //             'payout_account_snapshot',
    //             'eligibility_snapshot',
    //             'authorized_at',
    //             'requested_at',
    //         ])) {
    //             throw new LogicException(
    //                 'Payout request identity and amounts are immutable.'
    //             );
    //         }
    //
    //         $original = $payout->getOriginal('status');
    //
    //         // Only customer cancellation is implemented
    //         // during Phase 3D.2.
    //
    //         if ($original !== SavingsPayoutStatus::Requested
    //             || $payout->status !== SavingsPayoutStatus::Cancelled
    //             || $payout->active_slot !== null
    //             || $payout->cancelled_at === null
    //             || $payout->isDirty('settled_at')
    //         ) {
    //             throw new LogicException(
    //                 'Invalid payout request transition.'
    //             );
    //         }
    //     });
    //
    //     static::deleting(function (self $payout) {
    //
    //         throw new LogicException(
    //             'Payout request records cannot be deleted.'
    //         );
    //     });
    // }




    protected static function booted(): void
    {
        static::updating(function (self $payout) {

            if ($payout->isDirty([
                'reference',
                'request_token',
                'user_id',
                'savings_challenge_id',
                'customer_payout_account_id',
                'savings_challenge_maturity_id',
                'type',
                'currency',
                'gross_amount',
                'deduction_amount',
                'net_amount',
                'payout_account_snapshot',
                'eligibility_snapshot',
                'authorized_at',
                'requested_at',
            ])) {
                throw new LogicException(
                    'Payout request identity and amounts are immutable.'
                );
            }

            $original = $payout->getOriginal('status');

            if (!$original->canTransitionTo($payout->status)) {

                throw new LogicException(
                    'Invalid payout status transition.'
                );
            }

            $expectedSlot = $payout->status
                ->releasesRequestSlot()
                    ? null
                    : 1;

            if ($payout->active_slot !== $expectedSlot) {

                throw new LogicException(
                    'Invalid payout request slot.'
                );
            }
        });

        static::deleting(function (self $payout) {

            throw new LogicException(
                'Payout request records cannot be deleted.'
            );
        });
    }


    public function reviews(): HasMany
    {
        return $this->hasMany(
            SavingsPayoutReview::class
        );
    }

    public function assignedOfficer(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'assigned_to'
        );
    }

    public function reviewingOfficer(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'reviewed_by'
        );
    }

    public function authorizingOfficer(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'authorized_by'
        );
    }

    public function rejectingOfficer(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'rejected_by'
        );
    }





}
