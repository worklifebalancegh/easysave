<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SavingsChallengeAcceptance extends Model
{
    //
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['accepted_at' => 'datetime'];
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
