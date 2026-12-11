<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommunicationConsentEvent extends Model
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
            'previous_settings' => 'array',
            'new_settings' => 'array',
            'preference_version' => 'integer',
            'occurred_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected static function booted(): void
    {
        static::updating(function () {

            throw new \LogicException(
                'Communication consent events '
                . 'cannot be modified.'
            );
        });

        static::deleting(function () {

            throw new \LogicException(
                'Communication consent events '
                . 'cannot be deleted through ordinary '
                . 'model operations.'
            );
        });
    }
    
}
