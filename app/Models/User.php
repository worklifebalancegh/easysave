<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;


#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable, HasRoles;

    protected $fillable = [
      'name',
      'email',
      'phone',
      'password',
      'verification_code',
      'is_active',
      'last_login_at',
      'last_login_ip',
      'code_expires_at',
      'code_sent_at',
      'must_change_password',
      'account_status',
      'account_approved_at',
      'account_approved_by',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'code_expires_at' => 'datetime',
            'code_sent_at' => 'datetime',
            'last_login_at' => 'datetime',
            'account_approved_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
        ];
    }

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'verification_code',
        'staff_access_version',
        'onboarded_by_staff_id',
        'code_expires_at',
        'code_sent_at',
    ];

    public function hasConfirmedTwoFactorAuthentication(): bool
    {
        return filled($this->two_factor_secret)
            && $this->two_factor_confirmed_at !== null;
    }

    // Send email verification code
    public function sendEmailVerificationNotification()
    {
        //$code = rand(100000, 999999);
        $code = (string) random_int(100000, 999999);

        $this->forceFill([
            'verification_code' => $code,
            'code_expires_at' => now()->addMinutes(10),
            'code_sent_at' => now(),
        ])->save();

        $this->notify(new \App\Notifications\VerifyEmailWithCode($code));
    }

    // Users that have not logged in 30 days
    public function isStale(): bool
    {
        return $this->last_login_at && $this->last_login_at->lt(now()->subDays(30));
    }


    /**
     * A user has one customer profile.
     */
    public function customerProfile(): HasOne
    {
        return $this->hasOne(CustomerProfile::class);
    }

    public function accountReviews(): HasMany
    {
        return $this->hasMany(AccountReview::class);
    }

    public function savingsChallenges(): HasMany
    {
        return $this->hasMany(SavingsChallenge::class);
    }

    public function profileCorrectionRequests(): HasMany
    {
        return $this->hasMany(
            ProfileCorrectionRequest::class
        );
    }


    public function beneficiaryNominations(): HasMany
    {
        return $this->hasMany(
            BeneficiaryNomination::class
        );
    }

    public function currentBeneficiaryNomination(): HasOne
    {
        return $this->hasOne(
            BeneficiaryNomination::class
        )->ofMany('version', 'max');
    }


    public function payoutAccounts(): HasMany
    {
        return $this->hasMany(
            CustomerPayoutAccount::class
        );
    }

    public function defaultPayoutAccount(): HasOne
    {
        return $this->hasOne(
            CustomerPayoutAccount::class
        )
            ->verified()
            ->where('is_default', true);
    }

    public function securityEvents(): HasMany
    {
        return $this->hasMany(
            AccountSecurityEvent::class
        );
    }

    public function communicationPreference(): HasOne
    {
        return $this->hasOne(
            CommunicationPreference::class
        );
    }

    public function communicationConsentEvents(): HasMany
    {
        return $this->hasMany(
            CommunicationConsentEvent::class
        );
    }

    public function supportTickets(): HasMany
    {
        return $this->hasMany(
            SupportTicket::class,
            'user_id'
        );
    }

    public function assignedSupportTickets(): HasMany
    {
        return $this->hasMany(
            SupportTicket::class,
            'assigned_to'
        );
    }

    public function payoutRequests(): HasMany
    {
        return $this->hasMany(
            SavingsPayoutRequest::class
        );
    }




}
