<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Payment extends Model
{
    //
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'customer_paid_at' => 'datetime',
            'submitted_at' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function recordedByStaff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_staff_id');
    }

    public function challenge(): BelongsTo
    {
        return $this->belongsTo(SavingsChallenge::class, 'savings_challenge_id');
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(PaymentDestination::class, 'payment_destination_id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(PaymentReview::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(ContributionAllocation::class);
    }

    public function ledgerTransaction(): HasOne
    {
        return $this->hasOne(LedgerTransaction::class);
    }

    public function reconciliation()
    {
        return $this->hasOne(PaymentReconciliation::class);
    }

    public function receipt()
    {
        return $this->hasOne(PaymentReceipt::class);
    }

}
