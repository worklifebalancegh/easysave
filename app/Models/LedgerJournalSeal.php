<?php

namespace App\Models;

use App\Models\Concerns\PreventsFinancialMutation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LedgerJournalSeal extends Model
{
    use PreventsFinancialMutation;

    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'total_debits' => 'decimal:2',
            'total_credits' => 'decimal:2',
            'sealed_at' => 'immutable_datetime',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(
            LedgerTransaction::class,
            'ledger_transaction_id'
        );
    }

    public function officer(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'sealed_by'
        );
    }
}
