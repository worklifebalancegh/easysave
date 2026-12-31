<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssistedSavingsEnrollment extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2', 'target_amount' => 'decimal:2',
            'start_date' => 'date', 'end_date' => 'date',
            'product_version' => 'integer', 'resolved_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function preparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(SavingsProduct::class, 'savings_product_id')->withTrashed();
    }

    public function agreement(): BelongsTo
    {
        return $this->belongsTo(SavingsProductAgreement::class, 'savings_product_agreement_id');
    }

    public function challenge(): BelongsTo
    {
        return $this->belongsTo(SavingsChallenge::class, 'savings_challenge_id');
    }
}
