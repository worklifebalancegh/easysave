<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SavingsSchedule extends Model
{
    //
    protected $guarded = ['*'];

    protected $fillable = [
        'savings_challenge_id',
        'period_number',
        'due_date',
        'expected_amount',
        'paid_amount',
        'status',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'expected_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }

    public function challenge(): BelongsTo
    {
        return $this->belongsTo(
            SavingsChallenge::class,
            'savings_challenge_id'
        );
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(
            ContributionAllocation::class,
            'savings_schedule_id'
        );
    }

    public function scopeOutstanding(
        Builder $query
    ): Builder {

        return $query->whereColumn(
            'paid_amount',
            '<',
            'expected_amount'
        );
    }

    public function scopeOverdue(
        Builder $query,
        ?string $asOf = null
    ): Builder {

        $asOf ??= today('Africa/Accra')->toDateString();

        return $query
            ->where('due_date', '<', $asOf)
            ->outstanding();
    }

    public function getOutstandingAmountAttribute(): string
    {
        $amount = bcsub(
            (string) $this->expected_amount,
            (string) $this->paid_amount,
            2
        );

        return bccomp($amount, '0.00', 2) < 0
            ? '0.00'
            : $amount;
    }


}
