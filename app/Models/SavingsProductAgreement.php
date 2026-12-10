<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SavingsProductAgreement extends Model
{
    //
    protected $guarded = ['*'];


    protected static function booted(): void
    {
        static::updating(function (
            SavingsProductAgreement $agreement
        ) {

            $protected =

                $agreement->getRawOriginal('status') !== 'draft'

                || $agreement->getRawOriginal('published_at')
                    !== null

                || \App\Models\SavingsChallengeAcceptance::query()
                    ->where(
                        'savings_product_agreement_id',
                        $agreement->id
                    )->exists();

            if (!$protected) {
                return;
            }

            if ($agreement->isDirty([
                'savings_product_id',
                'version',
                'title',
                'content',
                'content_hash',
                'published_at',
                'published_by',
            ])) {

                throw new \LogicException(
                    'Published agreement content cannot be modified. '
                    . 'Create a new agreement version instead.'
                );
            }

            if (
                $agreement->isDirty('status')

                && !(
                    $agreement->getRawOriginal('status')
                        === 'published'

                    && $agreement->status === 'superseded'
                )
            ) {

                throw new \LogicException(
                    'Invalid published agreement status transition.'
                );
            }
        });

        static::deleting(function (
            SavingsProductAgreement $agreement
        ) {

            if (
                $agreement->status !== 'draft'

                || $agreement->published_at !== null

                || \App\Models\SavingsChallengeAcceptance::query()
                    ->where(
                        'savings_product_agreement_id',
                        $agreement->id
                    )->exists()
            ) {

                throw new \LogicException(
                    'Published or accepted agreements '
                    . 'cannot be deleted.'
                );
            }
        });
    }


    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(
            SavingsProduct::class,
            'savings_product_id'
        );
    }

}
