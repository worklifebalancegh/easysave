<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProfileCorrectionRequest extends Model
{
    //
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    protected $guarded = ['*'];

    protected $hidden = [
        'current_value',
        'proposed_value',
        'reason',
        'review_notes',
        'previous_kyc_submission_id',
    ];

    protected function casts(): array
    {
        return [
            'current_value' => 'encrypted',
            'proposed_value' => 'encrypted',
            'reason' => 'encrypted',
            'review_notes' => 'encrypted',

            'requires_reverification' => 'boolean',

            'reviewed_at' => 'datetime',
            'applied_at' => 'datetime',
        ];
    }

    public static function supportedFields(): array
    {
        return [
            'name' => 'Full Legal Name',
            'date_of_birth' => 'Date of Birth',
            'gender' => 'Gender',
            'residential_address' => 'Residential Address',
            'digital_address' => 'GhanaPost GPS Address',
            'city' => 'City / Town',
            'region' => 'Region',
        ];
    }

    public function getFieldLabelAttribute(): string
    {
        return self::supportedFields()[$this->field]
            ?? 'Unknown Field';
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::PENDING => 'Awaiting Review',
            self::APPROVED => 'Approved',
            self::REJECTED => 'Rejected',
            default => 'Unknown',
        };
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function customerProfile(): BelongsTo
    {
        return $this->belongsTo(
            CustomerProfile::class
        );
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'reviewed_by'
        );
    }

}
