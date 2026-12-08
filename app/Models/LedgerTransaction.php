<?php

namespace App\Models;

use App\Models\Concerns\PreventsFinancialMutation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class LedgerTransaction extends Model
{
    use PreventsFinancialMutation;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'posted_at' => 'immutable_datetime',
            'metadata' => 'array',
        ];
    }

    public function entries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function customerEntries(): HasMany
    {
        return $this->hasMany(
            CustomerLedgerEntry::class
        );
    }

    public function contributionAttribution(): HasOne
    {
        return $this->hasOne(
            ContributionAccountAttribution::class
        );
    }

    public function seal(): HasOne
    {
        return $this->hasOne(
            LedgerJournalSeal::class
        );
    }

    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'posted_by'
        );
    }

    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(
            self::class,
            'reversal_of_id'
        );
    }

    public function isSealed(): bool
    {
        return $this->seal()->exists();
    }
}
