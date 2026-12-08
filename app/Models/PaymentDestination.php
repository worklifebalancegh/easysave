<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Builder;


class PaymentDestination extends Model
{
    protected $fillable = [
        'name',
        'provider',
        'phone_number',
        'account_name',
        'currency',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'verified_at' => 'datetime',
        ];
    }

    public function statementBatches(): HasMany
    {
        return $this->hasMany(
            WalletStatementBatch::class
        );
    }

    public function walletTransactions(): HasMany
    {
        return $this->hasMany(
            WalletTransaction::class
        );
    }

    public function ledgerAccount(): BelongsTo
    {
        return $this->belongsTo(
            LedgerAccount::class,
            'ledger_account_id'
        );
    }

    // public function externalFinancialAccount(): HasOne
    // {
    //     return $this->hasOne(
    //         ExternalFinancialAccount::class,
    //         'payment_destination_id'
    //     );
    // }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'created_by'
        );
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'verified_by'
        );
    }

    public function isIndependentlyVerified(): bool
    {
        return $this->verification_status === 'verified'
            && $this->verified_at !== null
            && $this->verified_by !== null
            && $this->created_by !== null
            && (int) $this->verified_by
                !== (int) $this->created_by;
    }

    public function acceptsCollections(): bool
    {
        return $this->is_active
            && $this->isIndependentlyVerified();
    }


    // public function scopeAvailableForCollections(
    //     Builder $query
    // ): Builder {
    //
    //     return $query
    //         ->where('is_active', true)
    //
    //         ->where('verification_status', 'verified')
    //
    //         ->whereNotNull('created_by')
    //
    //         ->whereNotNull('verified_at')
    //
    //         ->whereNotNull('verified_by')
    //
    //         ->whereColumn(
    //             'created_by',
    //             '<>',
    //             'verified_by'
    //         )
    //
    //         ->whereNotNull('ledger_account_id')
    //
    //         ->whereHas(
    //             'externalFinancialAccount',
    //             function (Builder $account) {
    //
    //                 $account
    //                     ->where('status', 'active')
    //
    //                     ->where('account_type', 'mobile_money')
    //
    //                     ->whereNotNull('verified_at')
    //
    //                     ->whereNotNull('verified_by')
    //
    //                     ->whereColumn(
    //                         'external_financial_accounts.created_by',
    //                         '<>',
    //                         'external_financial_accounts.verified_by'
    //                     )
    //
    //                     ->whereColumn(
    //                         'external_financial_accounts.ledger_account_id',
    //                         'payment_destinations.ledger_account_id'
    //                     )
    //
    //                     ->whereColumn(
    //                         'external_financial_accounts.currency',
    //                         'payment_destinations.currency'
    //                     );
    //             }
    //         );
    // }


    public function externalFinancialAccount(): HasOne
    {
        return $this->hasOne(
            ExternalFinancialAccount::class,
            'payment_destination_id'
        );
    }

    public function scopeAvailableForCollection(
        Builder $query
    ): Builder {

        return $query
            ->where('is_active', true)
            ->where('verification_status', 'verified')
            ->whereNotNull('verified_at')
            ->where('currency', 'GHS')
            ->whereHas(
                'externalFinancialAccount',
                function (Builder $query) {

                    $query
                        ->where('status', 'active')
                        ->where('account_type', 'mobile_money')
                        ->where('currency', 'GHS')
                        ->whereNotNull('verified_at');

                }
            );
    }



}
