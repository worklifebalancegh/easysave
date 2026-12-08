<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExternalFinancialAccount extends Model
{
    //
    protected $guarded = ['*'];

    protected $hidden = [
        'account_identifier_hash',
    ];

    protected function casts(): array
    {
        return [
            'verified_at' => 'datetime',
        ];
    }

    public function ledgerAccount(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class);
    }

    public function paymentDestination(): BelongsTo
    {
        return $this->belongsTo(PaymentDestination::class);
    }

    public function statements(): HasMany
    {
        return $this->hasMany(ExternalStatement::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(
            ExternalFinancialAccountReview::class
        );
    }

}
