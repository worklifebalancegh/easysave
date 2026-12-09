<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class BeneficiaryNomination extends Model
{
    //
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'accepted_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException(
                'Beneficiary nominations cannot be modified.'
            );
        });

        static::deleting(function () {
            throw new LogicException(
                'Beneficiary nominations cannot be deleted.'
            );
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function beneficiaries(): HasMany
    {
        return $this->hasMany(Beneficiary::class);
    }

    public function isRevoked(): bool
    {
        return $this->type === 'revocation';
    }

    public function getTotalAllocationAttribute(): int
    {
        return (int) $this->beneficiaries
            ->sum('allocation_percentage');
    }
    
}
