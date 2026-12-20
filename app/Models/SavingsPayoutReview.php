<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class SavingsPayoutReview extends Model
{
    public $timestamps = false;

    protected $guarded = ['*'];

    protected $hidden = [
        'assessment_snapshot',
        'remarks',
    ];

    protected function casts(): array
    {
        return [
            'checklist' => 'array',
            'assessment_snapshot' => 'array',
            'reviewed_at' => 'immutable_datetime',
            'review_round' => 'integer',
        ];
    }

    public function payout(): BelongsTo
    {
        return $this->belongsTo(
            SavingsPayoutRequest::class,
            'savings_payout_request_id'
        );
    }

    public function officer(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'officer_id'
        );
    }

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException(
                'Payout reviews are immutable.'
            );
        });

        static::deleting(function () {
            throw new LogicException(
                'Payout reviews cannot be deleted.'
            );
        });
    }
}
