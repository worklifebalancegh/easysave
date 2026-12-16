<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupportAttachment extends Model
{
    //
    public $timestamps = false;

    protected $guarded = ['*'];

    protected $hidden = [
        'storage_disk',
        'storage_path',
        'sha256',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'file_size' => 'integer',
        ];
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(SupportMessage::class);
    }
    
}
