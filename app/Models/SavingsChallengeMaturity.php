<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class SavingsChallengeMaturity extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'maturity_date' => 'immutable_date',
            'confirmed_at' => 'immutable_datetime',
        ];
    }

    public function challenge(): BelongsTo
    {
        return $this->belongsTo(
            SavingsChallenge::class,
            'savings_challenge_id'
        );
    }

    public function acceptance(): BelongsTo
    {
        return $this->belongsTo(
            SavingsChallengeAcceptance::class,
            'savings_challenge_acceptance_id'
        );
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'recorded_by'
        );
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'confirmed_by'
        );
    }

    public function isConfirmed(): bool
    {
        return $this->confirmed_at !== null
            && $this->confirmed_by !== null
            && (int) $this->recorded_by
                !== (int) $this->confirmed_by;
    }

    protected static function booted(): void
    {
        static::updating(function (self $record) {

            if ($record->getOriginal('confirmed_at') !== null) {
                throw new LogicException(
                    'Confirmed maturity records are immutable.'
                );
            }

            if ($record->isDirty([
                'savings_challenge_id',
                'savings_challenge_acceptance_id',
                'recorded_by',
                'agreement_hash',
            ])) {
                throw new LogicException(
                    'Maturity record identity cannot be changed.'
                );
            }
        });

        static::deleting(function (self $record) {

            throw new LogicException(
                'Maturity records cannot be deleted.'
            );
        });
    }
}
