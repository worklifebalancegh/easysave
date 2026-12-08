<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use App\Enums\SavingsChallengeStatus;

class SavingsChallenge extends Model
{
    //
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'status' => SavingsChallengeStatus::class,
            'product_snapshot' => 'array',
            'base_amount' => 'decimal:2',
            'target_amount' => 'decimal:2',
            'total_contributed' => 'decimal:2',
            'start_date' => 'date',
            'end_date' => 'date',
            'activated_at' => 'datetime',
            'completed_at' => 'datetime',
            'activation_reviewed_at' => 'datetime',
            'fully_funded_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(
            SavingsProduct::class,
            'savings_product_id'
        );
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(SavingsSchedule::class);
    }

    public function acceptance()
    {
        return $this->hasOne(SavingsChallengeAcceptance::class);
    }

    public function activator()
    {
        return $this->belongsTo(User::class, 'activated_by');
    }

}
