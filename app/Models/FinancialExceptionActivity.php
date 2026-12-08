<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\PreventsFinancialMutation;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinancialExceptionActivity extends Model
{
    //
    use PreventsFinancialMutation;

    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function exception(): BelongsTo
    {
        return $this->belongsTo(
            FinancialReconciliationException::class,
            'financial_reconciliation_exception_id'
        );
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
    
}
