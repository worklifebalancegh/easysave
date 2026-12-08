<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;


class KycReview extends Model
{
    //
    protected $fillable = [
        'customer_profile_id',
        'reviewed_by',
        'submission_id',
        'previous_status',
        'new_status',
        'reason',
    ];

    public function customerProfile(): BelongsTo
    {
        return $this->belongsTo(CustomerProfile::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

}
