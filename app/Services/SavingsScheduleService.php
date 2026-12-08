<?php

namespace App\Services;

use App\Models\SavingsProduct;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class SavingsScheduleService
{
    public function generate(
        SavingsProduct $product,
        string $amount,
        string $startDate
    ): array {
        $this->validateProduct($product);

        $base = $this->toPesewas($amount);

        if ($base <= 0) {

            throw ValidationException::withMessages([
                'amount' => 'Your contribution must be greater than zero.',
            ]);
        }

        $minimum = $this->toPesewas($product->minimum_amount);

        if ($base < $minimum) {
            throw ValidationException::withMessages([
                'amount' => 'The amount is below the product minimum.',
            ]);
        }

        if ($product->maximum_amount !== null) {
            $maximum = $this->toPesewas(
                $product->maximum_amount
            );

            if ($base > $maximum) {
                throw ValidationException::withMessages([
                    'amount' => 'The amount exceeds the product maximum.',
                ]);
            }
        }


        $multiplier = $product->amount_rule === 'incremental'
            ? intdiv(
                $product->periods * ($product->periods + 1),
                2
            )
            : $product->periods;

        // Maximum value supported by DECIMAL(15, 2),
        // expressed in pesewas.

        $maximumTargetPesewas = 999999999999999;

        if (
            $base > intdiv(
                $maximumTargetPesewas,
                $multiplier
            )
        ) {
            throw ValidationException::withMessages([
                'amount' =>
                    'The calculated savings target is too large. '
                    . 'Please choose a smaller contribution amount.',
            ]);
        }


        $start = CarbonImmutable::parse($startDate)->startOfDay();

        $this->validateStartDate($product, $start);

        $rows = [];
        $total = 0;

        for ($period = 1; $period <= $product->periods; $period++) {
            $multiplier = $product->amount_rule === 'incremental'
                ? $period
                : 1;

            $pesewas = $base * $multiplier;

            $dueDate = match ($product->frequency) {
                'daily' => $start->addDays($period - 1),
                'weekly' => $start->addWeeks($period - 1),
                'monthly' => $start->addMonthsNoOverflow(
                    $period - 1
                ),
            };

            $rows[] = [
                'period_number' => $period,
                'due_date' => $dueDate->toDateString(),
                'expected_amount' => $this->toGhs($pesewas),
                'paid_amount' => '0.00',
                'status' => 'pending',
            ];

            $total += $pesewas;
        }

        return [
            'start_date' => $rows[0]['due_date'],
            'end_date' => end($rows)['due_date'],
            'target_amount' => $this->toGhs($total),
            'schedules' => $rows,
        ];
    }

    private function validateProduct(SavingsProduct $product): void
    {
        if (!in_array($product->frequency, [
            'daily', 'weekly', 'monthly'
        ], true)) {
            throw new InvalidArgumentException(
                'Unsupported contribution frequency.'
            );
        }

        if (!in_array($product->amount_rule, [
            'fixed', 'incremental'
        ], true)) {
            throw new InvalidArgumentException(
                'Unsupported amount rule.'
            );
        }

        if ($product->periods < 1 || $product->periods > 366) {
            throw new InvalidArgumentException(
                'Invalid number of periods.'
            );
        }

        if (!in_array($product->start_rule, [
            'calendar_year',
            'calendar_month',
            'flexible',
        ], true)) {

            throw new InvalidArgumentException(
                'Unsupported savings start rule.'
            );
        }
        
    }

    private function validateStartDate(
        SavingsProduct $product,
        CarbonImmutable $start
    ): void {
        if ($product->start_rule === 'calendar_year'
            && ($start->month !== 1 || $start->day !== 1)) {
            throw ValidationException::withMessages([
                'start_date' => 'This challenge must begin on January 1.',
            ]);
        }

        if ($product->start_rule === 'calendar_month'
            && $start->day !== 1) {
            throw ValidationException::withMessages([
                'start_date' => 'This challenge must begin on the first day of a month.',
            ]);
        }

        // A 30-day calendar-month challenge must fit within
        // the selected month. February is therefore excluded.
        if ($product->start_rule === 'calendar_month'
            && $product->frequency === 'daily'
            && $product->periods === 30
            && $start->daysInMonth < 30) {
            throw ValidationException::withMessages([
                'start_date' => 'Select a month with at least 30 days.',
            ]);
        }
    }

    private function toPesewas(string $amount): int
    {
        if (!preg_match(
            '/^\d{1,13}(?:\.\d{1,2})?$/',
            $amount
        )) {
            throw ValidationException::withMessages([
                'amount' => 'Enter a valid amount with up to two decimal places.',
            ]);
        }

        [$whole, $fraction] = array_pad(
            explode('.', $amount, 2),
            2,
            '0'
        );

        return ((int) $whole * 100)
            + (int) str_pad($fraction, 2, '0');
    }

    private function toGhs(int $pesewas): string
    {
        return intdiv($pesewas, 100)
            . '.'
            . str_pad(
                (string) ($pesewas % 100),
                2,
                '0',
                STR_PAD_LEFT
            );
    }
}
