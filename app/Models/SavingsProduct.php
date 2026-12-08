<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;

class SavingsProduct extends Model
{
    //
    use SoftDeletes;

    protected $fillable = [
        'name',
        'code',
        'description',
        'category',
        'frequency',
        'amount_rule',
        'start_rule',
        'periods',
        'minimum_amount',
        'maximum_amount',
        'status',
        'version',
    ];

    protected function casts(): array
    {
        return [
            'periods' => 'integer',
            'minimum_amount' => 'decimal:2',
            'maximum_amount' => 'decimal:2',
            'version' => 'integer',
        ];
    }

    public function challenges(): HasMany
    {
        return $this->hasMany(SavingsChallenge::class);
    }

    public function agreements()
    {
        return $this->hasMany(SavingsProductAgreement::class);
    }

    public function publishedAgreement()
    {
        return $this->hasOne(SavingsProductAgreement::class)
            ->where('status', 'published')
            ->latestOfMany('version');
    }


    public function scopeAvailableForEnrollment(
        Builder $query
    ): Builder {

        return $query
            ->where('status', 'active')
            ->whereHas('publishedAgreement');
    }

    public function getDiscoveryCategoryAttribute(): string
    {
        return match ($this->frequency) {
            'weekly' => 'Weekly Savings',
            'monthly' => 'Monthly Savings',
            'daily' => 'Daily Susu',
            default => 'Other Savings',
        };
    }

    public function getContributionLabelAttribute(): string
    {
        return match ($this->amount_rule) {
            'incremental' => 'Increasing Contributions',
            'fixed' => 'Fixed Contributions',
            default => ucfirst($this->amount_rule),
        };
    }

    public function getStartLabelAttribute(): string
    {
        return match ($this->start_rule) {
            'calendar_year' => 'January 1',
            'calendar_month' => 'First day of the month',
            'flexible' => 'Flexible start date',
            default => 'See product terms',
        };
    }

    public function getCustomerDescriptionAttribute(): string
    {
        if (filled($this->description)) {
            return $this->description;
        }

        return match ($this->amount_rule) {
            'incremental' =>
                'Build your savings gradually with contributions '
                . 'that increase every period.',

            'fixed' =>
                'Build consistent savings by contributing the '
                . 'same amount throughout your challenge.',

            default =>
                'Achieve your savings goals with a structured '
                . 'contribution plan.',
        };
    }



}
