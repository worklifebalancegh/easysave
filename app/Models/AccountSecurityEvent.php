<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccountSecurityEvent extends Model
{
    //
    public $timestamps = false;

    protected $guarded = ['*'];

    protected $hidden = [
        'ip_address',
        'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getDescriptionAttribute(): string
    {
        return match ($this->event) {

            'login_successful' =>
                'Successful account login',

            'password_changed' =>
                'Account password changed',

            'password_reset' =>
                'Account password reset',

            'two_factor_setup_started' =>
                'Two-factor authentication setup started',

            'two_factor_confirmed' =>
                'Two-factor authentication enabled',

            'two_factor_disabled' =>
                'Two-factor authentication disabled',

            'recovery_codes_regenerated' =>
                'Recovery codes regenerated',

            'other_sessions_revoked' =>
                'Other login sessions terminated',

            default =>
                'Account security activity',
        };
    }

    protected static function booted(): void
    {
        static::updating(function () {
            throw new \LogicException(
                'Security events cannot be modified.'
            );
        });

        static::deleting(function () {
            throw new \LogicException(
                'Security events cannot be deleted '
                . 'through ordinary model operations.'
            );
        });
    }
    
}
