<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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


}
