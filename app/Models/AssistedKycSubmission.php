<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssistedKycSubmission extends Model
{
    protected $primaryKey = 'submission_id';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['authorization_recorded_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Assisted KYC attribution cannot be modified.'));
        static::deleting(fn () => throw new \LogicException('Assisted KYC attribution cannot be deleted.'));
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function authorizationDocument(): BelongsTo
    {
        return $this->belongsTo(KycDocument::class, 'authorization_document_id');
    }
}
