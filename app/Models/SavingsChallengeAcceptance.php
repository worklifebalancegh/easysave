<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SavingsChallengeAcceptance extends Model
{
    //
    protected $guarded = ['*'];

    protected $hidden = [
        'ip_address',
        'user_agent',
    ];

    protected function casts(): array
    {
        return ['accepted_at' => 'datetime'];
    }


    protected static function booted(): void
    {
        static::updating(function () {

            throw new \LogicException(
                'Savings agreement acceptance records '
                . 'cannot be modified.'
            );
        });

        static::deleting(function () {

            throw new \LogicException(
                'Savings agreement acceptance records '
                . 'cannot be deleted.'
            );
        });
    }


    public function challenge(): BelongsTo
    {
        return $this->belongsTo(
            SavingsChallenge::class,
            'savings_challenge_id'
        );
    }

    public function agreement(): BelongsTo
    {
        return $this->belongsTo(
            SavingsProductAgreement::class,
            'savings_product_agreement_id'
        );
    }

}
