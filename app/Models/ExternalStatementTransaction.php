<?php

namespace App\Models;

use App\Enums\ExternalTransactionDirection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExternalStatementTransaction extends Model
{
    //
    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'direction' => ExternalTransactionDirection::class,
            'amount' => 'decimal:2',
            'running_balance' => 'decimal:2',
            'transaction_at' => 'immutable_datetime',
            'value_at' => 'immutable_datetime',
            'created_at' => 'datetime',
        ];
    }

    public function statement(): BelongsTo
    {
        return $this->belongsTo(
            ExternalStatement::class,
            'external_statement_id'
        );
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(
            ExternalFinancialAccount::class,
            'external_financial_account_id'
        );
    }

    public function walletTransaction(): BelongsTo
    {
        return $this->belongsTo(WalletTransaction::class);
    }

    public function match(): HasOne
    {
        return $this->hasOne(ExternalTransactionMatch::class, 'external_statement_transaction_id');
    }

    public function matchProposals(): HasMany
    {
        return $this->hasMany(
            ExternalMatchProposal::class
        );
    }

}
