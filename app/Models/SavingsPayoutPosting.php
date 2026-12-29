<?php

namespace App\Models;

use App\Enums\SavingsPayoutPostingType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class SavingsPayoutPosting extends Model
{
    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [

            'posting_type' =>
                SavingsPayoutPostingType::class,

            'amount' => 'decimal:2',

            'posted_at' => 'immutable_datetime',

        ];
    }

    public function payout(): BelongsTo
    {
        return $this->belongsTo(
            SavingsPayoutRequest::class,
            'savings_payout_request_id'
        );
    }

    public function ledgerTransaction(): BelongsTo
    {
        return $this->belongsTo(
            LedgerTransaction::class
        );
    }

    public function postingOfficer(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'posted_by'
        );
    }

    protected static function booted(): void
    {
        static::updating(function () {

            throw new LogicException(
                'Payout financial postings are immutable.'
            );

        });

        static::deleting(function () {

            throw new LogicException(
                'Payout financial postings cannot be deleted.'
            );

        });
    }
}
