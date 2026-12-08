<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KycDocument extends Model
{
    //
    protected $fillable = [
        'customer_profile_id',
        'submission_id',
        'document_type',
        'storage_disk',
        'storage_path',
        'mime_type',
        'file_size',
        'sha256',
    ];

    public function customerProfile(): BelongsTo
    {
        return $this->belongsTo(CustomerProfile::class);
    }

}
