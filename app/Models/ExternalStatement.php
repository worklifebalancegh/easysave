<?php

namespace App\Models;

use App\Enums\ExternalStatementStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExternalStatement extends Model
{
    //
    protected $guarded = ['*'];

    protected $hidden = [
        'source_disk',
        'source_path',
    ];

    protected function casts(): array
    {
        return [
            'status' => ExternalStatementStatus::class,
            'opening_balance' => 'decimal:2',
            'closing_balance' => 'decimal:2',
            'total_credits' => 'decimal:2',
            'total_debits' => 'decimal:2',
            'period_start_at' => 'immutable_datetime',
            'period_end_at' => 'immutable_datetime',
            'submitted_at' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(
            ExternalFinancialAccount::class,
            'external_financial_account_id'
        );
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(ExternalStatementTransaction::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(ExternalStatementReview::class);
    }

    public function reconciliationRuns(): HasMany
    {
        return $this->hasMany(ExternalReconciliationRun::class);
    }

    public function importer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'imported_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
    
}
