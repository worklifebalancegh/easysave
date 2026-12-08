<?php

namespace App\Models;

use App\Models\Concerns\PreventsFinancialMutation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContributionAccountAttribution extends Model
{
    //
    use PreventsFinancialMutation;

    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'posted_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(
            LedgerTransaction::class,
            'ledger_transaction_id'
        );
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function externalAccount(): BelongsTo
    {
        return $this->belongsTo(
            ExternalFinancialAccount::class,
            'external_financial_account_id'
        );
    }

    public function ledgerAccount(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class);
    }

    public function paymentDestination(): BelongsTo
    {
        return $this->belongsTo(
            PaymentDestination::class
        );
    }

    public function walletTransaction(): BelongsTo
    {
        return $this->belongsTo(
            WalletTransaction::class
        );
    }

}
