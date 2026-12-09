<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class Beneficiary extends Model
{
    //
    protected $guarded = ['*'];

    protected $hidden = [
        'full_name',
        'phone_number',
        'date_of_birth',
        'residential_address',
    ];

    protected function casts(): array
    {
        return [
            'full_name' => 'encrypted',
            'phone_number' => 'encrypted',
            'date_of_birth' => 'encrypted',
            'residential_address' => 'encrypted',
            'allocation_percentage' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException(
                'Historical beneficiary records '
                . 'cannot be modified.'
            );
        });

        static::deleting(function () {
            throw new LogicException(
                'Historical beneficiary records '
                . 'cannot be deleted.'
            );
        });
    }

    public function nomination(): BelongsTo
    {
        return $this->belongsTo(
            BeneficiaryNomination::class,
            'beneficiary_nomination_id'
        );
    }

    public function getRelationshipLabelAttribute(): string
    {
        return config(
            'beneficiaries.relationships.'
                . $this->relationship,
            ucfirst($this->relationship)
        );
    }
    
}
