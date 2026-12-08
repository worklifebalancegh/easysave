<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FinancialReconciliationException extends Model
{
    //
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'expected_amount' => 'decimal:2',
            'actual_amount' => 'decimal:2',
            'resolved_at' => 'datetime',
            'investigation_started_at' => 'datetime',
            'resolution_requested_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(
            FinancialReconciliationRun::class,
            'financial_reconciliation_run_id'
        );
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'resolved_by'
        );
    }

    public function activities(): HasMany
    {
        return $this->hasMany(
            FinancialExceptionActivity::class,
            'financial_reconciliation_exception_id'
        )->orderBy('id');
    }

    public function investigator(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'investigated_by'
        );
    }

    public function resolutionRequester(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'resolution_requested_by'
        );
    }

    public function originalCheck(): BelongsTo
    {
        return $this->belongsTo(
            FinancialReconciliationCheck::class,
            'financial_reconciliation_check_id'
        );
    }

    public function confirmingCheck(): BelongsTo
    {
        return $this->belongsTo(
            FinancialReconciliationCheck::class,
            'confirming_check_id'
        );
    }

}
