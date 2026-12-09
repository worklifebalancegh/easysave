<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class CustomerPayoutAccountReview extends Model
{
    //
    protected $guarded = ['*'];

    public $timestamps = false;

    protected $hidden = [
        'notes',
        'evidence_reference',
    ];

    protected function casts(): array
    {
        return [
            'notes' => 'encrypted',

            'evidence_reference' => 'encrypted',

            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function () {

            throw new LogicException(
                'Payout account reviews cannot be modified.'
            );
        });

        static::deleting(function () {

            throw new LogicException(
                'Payout account reviews cannot be deleted.'
            );
        });
    }

    public function payoutAccount(): BelongsTo
    {
        return $this->belongsTo(
            CustomerPayoutAccount::class,
            'customer_payout_account_id'
        );
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'reviewed_by'
        );
    }
    
}
