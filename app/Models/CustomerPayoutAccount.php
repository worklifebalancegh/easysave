<?php

namespace App\Models;

use App\Enums\PayoutAccountStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class CustomerPayoutAccount extends Model
{
    //
    protected $guarded = ['*'];

    protected $hidden = [
        'account_holder_name',
        'account_identifier',
        'account_fingerprint',
        'branch_name',
    ];

    protected function casts(): array
    {
        return [
            'account_holder_name' => 'encrypted',
            'account_identifier' => 'encrypted',
            'branch_name' => 'encrypted',

            'status' => PayoutAccountStatus::class,

            'is_default' => 'boolean',

            'ownership_confirmed_at' =>
                'immutable_datetime',

            'verified_at' => 'immutable_datetime',

            'deactivated_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function ($account) {

            $protectedFields = [
                'reference',
                'user_id',
                'account_type',
                'provider_code',
                'account_holder_name',
                'account_identifier',
                'account_fingerprint',
                'masked_identifier',
                'branch_name',
                'currency',
                'ownership_confirmed_at',
                'created_at',
            ];

            if ($account->isDirty($protectedFields)) {

                throw new LogicException(
                    'Payout account identity cannot be modified. '
                    . 'Register a replacement account.'
                );
            }
        });

        static::deleting(function () {

            throw new LogicException(
                'Payout account records cannot be deleted.'
            );
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'verified_by'
        );
    }

    public function review(): HasOne
    {
        return $this->hasOne(
            CustomerPayoutAccountReview::class
        );
    }

    public function scopeVerified(
        Builder $query
    ): Builder {

        return $query
            ->where('status', 'verified')
            ->whereNotNull('verified_by')
            ->whereNotNull('verified_at')
            ->whereNull('deactivated_at');
    }

    public function scopeNonDeactivated(
        Builder $query
    ): Builder {

        return $query->where(
            'status',
            '!=',
            'deactivated'
        );
    }

    public function getProviderNameAttribute(): string
    {
        $group = $this->account_type === 'mobile_money'
            ? 'mobile_money_providers'
            : 'banks';

        return config(
            "payouts.{$group}.{$this->provider_code}",
            $this->provider_code
        );
    }

    public function getAccountTypeLabelAttribute(): string
    {
        return $this->account_type === 'mobile_money'
            ? 'Mobile Money'
            : 'Bank Account';
    }

    public function isVerified(): bool
    {
        return $this->status
                === PayoutAccountStatus::Verified

            && $this->verified_at !== null

            && $this->verified_by !== null

            && $this->deactivated_at === null;
    }


    public function payoutRequests(): HasMany
    {
        return $this->hasMany(
            SavingsPayoutRequest::class
        );
    }




}
