<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class SavingsPayoutEvent extends Model
{
    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'occurred_at' => 'immutable_datetime',
        ];
    }

    public function payout(): BelongsTo
    {
        return $this->belongsTo(
            SavingsPayoutRequest::class,
            'savings_payout_request_id'
        );
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'actor_id'
        );
    }

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException(
                'Payout events are immutable.'
            );
        });

        static::deleting(function () {
            throw new LogicException(
                'Payout events cannot be deleted.'
            );
        });
    }
}
