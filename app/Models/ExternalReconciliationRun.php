<?php

namespace App\Models;

use App\Models\Concerns\PreventsFinancialMutation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExternalReconciliationRun extends Model
{
    //
    use PreventsFinancialMutation;

    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'provider_opening_balance' => 'decimal:2',
            'provider_closing_balance' => 'decimal:2',
            'gl_opening_balance' => 'decimal:2',
            'gl_closing_balance' => 'decimal:2',
            'opening_difference' => 'decimal:2',
            'closing_difference' => 'decimal:2',
            'summary' => 'array',
            'snapshot_started_at' => 'datetime',
            'completed_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function statement(): BelongsTo
    {
        return $this->belongsTo(ExternalStatement::class, 'external_statement_id');
    }

    public function findings(): HasMany
    {
        return $this->hasMany(
            ExternalReconciliationFinding::class
        );
    }

}
