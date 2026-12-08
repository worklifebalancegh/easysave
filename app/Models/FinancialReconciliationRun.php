<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinancialReconciliationRun extends Model
{
    //
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'as_of_date' => 'date',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'summary' => 'array',
            'cutoff_at' => 'datetime',
            'snapshot_started_at' => 'datetime',
            'snapshot_metadata' => 'array',
            'not_evaluated_checks' => 'integer',
        ];
    }

    public function exceptions(): HasMany
    {
        return $this->hasMany(
            FinancialReconciliationException::class
        );
    }

    public function officer(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'initiated_by'
        );
    }

    public function checks(): HasMany
    {
        return $this->hasMany(
            FinancialReconciliationCheck::class,
            'financial_reconciliation_run_id'
        );
    }


}
