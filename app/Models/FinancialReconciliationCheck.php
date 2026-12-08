<?php

namespace App\Models;

use App\Models\Concerns\PreventsFinancialMutation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class FinancialReconciliationCheck extends Model
{
    //
    use PreventsFinancialMutation;

    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'expected_amount' => 'decimal:2',
            'actual_amount' => 'decimal:2',
            'evidence' => 'array',
            'checked_at' => 'datetime',
            'check_version' => 'integer',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(
            FinancialReconciliationRun::class,
            'financial_reconciliation_run_id'
        );
    }

    public function exception(): HasOne
    {
        return $this->hasOne(
            FinancialReconciliationException::class,
            'financial_reconciliation_check_id'
        );
    }
    
}
