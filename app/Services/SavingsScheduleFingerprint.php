<?php

namespace App\Services;

use Illuminate\Support\Collection;

class SavingsScheduleFingerprint
{
    public function fromGenerated(array $rows): string
    {
        return $this->hash(
            collect($rows)->map(fn ($row) => [
                'period' => (int) $row['period_number'],
                'date' => $row['due_date'],
                'amount' => $row['expected_amount'],
            ])->all()
        );
    }

    public function fromStored(Collection $rows): string
    {
        return $this->hash(
            $rows->sortBy('period_number')
                ->values()
                ->map(fn ($row) => [
                    'period' => (int) $row->period_number,
                    'date' => $row->due_date->toDateString(),
                    'amount' => $row->expected_amount,
                ])->all()
        );
    }

    private function hash(array $rows): string
    {
        return hash(
            'sha256',
            json_encode($rows, JSON_THROW_ON_ERROR)
        );
    }
}
