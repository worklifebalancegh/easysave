<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use App\Enums\SavingsChallengeStatus;
use Illuminate\Database\Eloquent\Builder;

class SavingsChallenge extends Model
{
    //
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'status' => SavingsChallengeStatus::class,
            'product_snapshot' => 'array',
            'base_amount' => 'decimal:2',
            'target_amount' => 'decimal:2',
            'total_contributed' => 'decimal:2',
            'start_date' => 'date',
            'end_date' => 'date',
            'activated_at' => 'datetime',
            'completed_at' => 'datetime',
            'activation_reviewed_at' => 'datetime',
            'fully_funded_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(
            SavingsProduct::class,
            'savings_product_id'
        );
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(SavingsSchedule::class);
    }

    public function acceptance()
    {
        return $this->hasOne(SavingsChallengeAcceptance::class);
    }

    public function activator()
    {
        return $this->belongsTo(User::class, 'activated_by');
    }



    public function payments(): HasMany
    {
        return $this->hasMany(
            Payment::class,
            'savings_challenge_id'
        );
    }

    public function scopeActive(
        Builder $query
    ): Builder {

        return $query->where(
            'status',
            SavingsChallengeStatus::Active->value
        );
    }

    public function scopeOverdue(
        Builder $query,
        ?string $asOf = null
    ): Builder {

        $asOf ??= today('Africa/Accra')->toDateString();

        return $query
            ->active()
            ->whereHas(
                'schedules',
                fn ($schedule) => $schedule->overdue($asOf)
            );
    }

    public function scopeFullyFunded(
        Builder $query
    ): Builder {

        return $query
            ->active()
            ->where('target_amount', '>', 0)
            ->whereColumn(
                'total_contributed',
                'target_amount'
            )
            ->whereHas('schedules')
            ->whereDoesntHave(
                'schedules',
                function ($schedule) {

                    $schedule->where(function ($q) {

                        $q->where('expected_amount', '<=', 0)
                            ->orWhereColumn(
                                'paid_amount',
                                '!=',
                                'expected_amount'
                            );
                    });
                }
            )
            ->whereRaw('
                savings_challenges.target_amount = (
                    SELECT COALESCE(SUM(ss.expected_amount), 0)
                    FROM savings_schedules ss
                    WHERE ss.savings_challenge_id =
                        savings_challenges.id
                )
            ');
    }

    public function scopeEndingWithin(
        Builder $query,
        int $days = 30,
        ?string $asOf = null
    ): Builder {

        $today = $asOf
            ? \Carbon\CarbonImmutable::parse(
                $asOf,
                'Africa/Accra'
            )
            : \Carbon\CarbonImmutable::today('Africa/Accra');

        return $query
            ->active()
            ->whereBetween('end_date', [
                $today->toDateString(),
                $today->addDays($days)->toDateString(),
            ]);
    }

    public function scopePastScheduledEnd(
        Builder $query,
        ?string $asOf = null
    ): Builder {

        $asOf ??= today('Africa/Accra')->toDateString();

        return $query
            ->active()
            ->where('end_date', '<', $asOf);
    }

    public function getFundingProgressAttribute(): string
    {
        if (
            bccomp(
                (string) $this->target_amount,
                '0.00',
                2
            ) <= 0
        ) {
            return '0.0';
        }

        return bcmul(
            bcdiv(
                (string) $this->total_contributed,
                (string) $this->target_amount,
                6
            ),
            '100',
            1
        );
    }

    public function getRemainingTargetAttribute(): string
    {
        $remaining = bcsub(
            (string) $this->target_amount,
            (string) $this->total_contributed,
            2
        );

        return bccomp($remaining, '0.00', 2) < 0
            ? '0.00'
            : $remaining;
    }



    public function maturity(): HasOne
    {
        return $this->hasOne(
            SavingsChallengeMaturity::class
        );
    }



    public function payoutRequests(): HasMany
    {
        return $this->hasMany(
            SavingsPayoutRequest::class
        );
    }

    public function blockingPayoutRequest(): HasOne
    {
        return $this->hasOne(
            SavingsPayoutRequest::class
        )->where('active_slot', 1);
    }



}
