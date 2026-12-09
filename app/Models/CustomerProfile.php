<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;


class CustomerProfile extends Model
{
    //
    use HasFactory;

    protected $fillable = [
        'user_id',

        // Personal information
        'date_of_birth',
        'gender',
        'occupation',

        // Residential information
        'residential_address',
        'digital_address',
        'city',
        'region',

        // Emergency contact
        'emergency_contact_name',
        'emergency_contact_phone',

        // Identity information
        'ghana_card_number',

        // KYC information
        'kyc_status',
        'kyc_submitted_at',
        'kyc_verified_at',
        'kyc_verified_by',
        'kyc_rejection_reason',

        'kyc_submission_id',
        'kyc_consented_at',

        // Profile image
        'profile_image',
        'profile_image_urlid',

        //Next of Kin
        'next_of_kin_relationship',
        'next_of_kin_address',
        'next_of_kin_updated_at',
    ];

    protected $hidden = [
        'ghana_card_number',
        'kyc_submission_id',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'kyc_submitted_at' => 'datetime',
            'kyc_verified_at' => 'datetime',

            // Automatically encrypt and decrypt the Ghana Card number.
            'ghana_card_number' => 'encrypted',
            'kyc_consented_at' => 'datetime',

            'next_of_kin_address' => 'encrypted',
            'next_of_kin_updated_at' => 'datetime',
        ];
    }

    /**
     * A customer profile belongs to one user.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The user who verified this customer's KYC.
     */
    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'kyc_verified_by'
        );
    }

    public function kycDocuments(): HasMany
    {
        return $this->hasMany(KycDocument::class);
    }

    public function kycReviews(): HasMany
    {
        return $this->hasMany(KycReview::class);
    }

    public function getMaskedGhanaCardNumberAttribute(): ?string
    {
        $number = $this->ghana_card_number;

        if (blank($number)) {
            return null;
        }

        return 'GHA-********' . substr($number, -3);
    }

    public function getKycStatusLabelAttribute(): string
    {
        return match ($this->kyc_status) {
            'verified' => 'Identity Verified',
            'pending' => 'Verification Under Review',
            'rejected' => 'Verification Unsuccessful',
            'unverified' => 'Identity Not Verified',
            default => 'Verification Required',
        };
    }

    public function canEditPersonalInformation(): bool
    {
        return in_array(
            $this->kyc_status,
            ['unverified', 'rejected'],
            true
        );
    }

    public function correctionRequests(): HasMany
    {
        return $this->hasMany(
            ProfileCorrectionRequest::class
        );
    }

    public function hasNextOfKin(): bool
    {
        return filled($this->emergency_contact_name)
            && filled($this->emergency_contact_phone)
            && filled($this->next_of_kin_relationship)
            && $this->next_of_kin_updated_at !== null;
    }

}
