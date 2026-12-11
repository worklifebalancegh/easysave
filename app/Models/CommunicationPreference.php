<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommunicationPreference extends Model
{
    //
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'preferences' => 'array',
            'version' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function allows(
        string $category,
        string $channel
    ): bool {

        return data_get(
            $this->preferences,
            $category . '.' . $channel,
            false
        ) === true;
    }
    
}
