<?php

namespace App\Services\Admin;

use App\Models\SavingsChallenge;
use App\Models\SavingsSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class SavingsOperationsService
{
    public function overview(): array
    {
        $today = CarbonImmutable::today(
            'Africa/Accra'
        )->toDateString();

        $base = SavingsChallenge::query();

        $active = (clone $base)->active();

        $statusCounts = (clone $base)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->toBase()
            ->pluck('total', 'status');

        $portfolio = (clone $active)
            ->selectRaw('
                COALESCE(SUM(target_amount), 0) as target,
                COALESCE(SUM(total_contributed), 0) as funded,
                COALESCE(SUM(
                    CASE
                        WHEN target_amount > total_contributed
                        THEN target_amount - total_contributed
                        ELSE 0
                    END
                ), 0) as outstanding
            ')
            ->toBase()
            ->first();

        $overdue = SavingsSchedule::query()
            ->overdue($today)
            ->whereHas(
                'challenge',
                fn ($query) => $query->active()
            )
            ->selectRaw('
                COUNT(*) as installments,
                COUNT(DISTINCT savings_challenge_id)
                    as challenges,
                COALESCE(
                    SUM(expected_amount - paid_amount),
                    0
                ) as amount
            ')
            ->toBase()
            ->first();

        $activeTarget = $this->money(
            $portfolio->target
        );

        $activeFunded = $this->money(
            $portfolio->funded
        );

        return [
            'as_of' => $today,

            'total_challenges' => $base->count(),

            'pending_enrollment' =>
                (int) $statusCounts->get('pending', 0),

            'pending_payment' =>
                (int) $statusCounts->get('pending_payment', 0),

            'active_challenges' =>
                (int) $statusCounts->get('active', 0),

            'completed_challenges' =>
                (int) $statusCounts->get('completed', 0),

            'suspended_challenges' =>
                (int) $statusCounts->get('suspended', 0),

            'active_savers' => (clone $active)
                ->distinct()
                ->count('user_id'),

            'active_target' => $activeTarget,

            'active_funded' => $activeFunded,

            'active_outstanding' => $this->money(
                $portfolio->outstanding
            ),

            'funding_progress' => $this->percentage(
                $activeFunded,
                $activeTarget
            ),

            'overdue_challenges' =>
                (int) $overdue->challenges,

            'overdue_installments' =>
                (int) $overdue->installments,

            'overdue_amount' => $this->money(
                $overdue->amount
            ),

            'fully_funded' => (clone $base)
                ->fullyFunded()
                ->count(),

            'ending_7_days' => (clone $base)
                ->endingWithin(7, $today)
                ->count(),

            'ending_30_days' => (clone $base)
                ->endingWithin(30, $today)
                ->count(),

            'past_scheduled_end' => (clone $base)
                ->pastScheduledEnd($today)
                ->count(),

            'products' => $this->productPerformance(),
        ];
    }

    public function productPerformance(): array
    {
        return DB::table('savings_challenges as sc')
            ->leftJoin(
                'savings_products as sp',
                'sp.id',
                '=',
                'sc.savings_product_id'
            )
            ->whereIn('sc.status', [
                'pending',
                'pending_payment',
                'active',
                'completed',
            ])
            ->selectRaw("
                sc.savings_product_id,
                sp.name as product_name,

                COUNT(*) as enrollments,

                COUNT(DISTINCT sc.user_id)
                    as customers,

                SUM(CASE
                    WHEN sc.status = 'active'
                    THEN 1 ELSE 0
                END) as active_challenges,

                SUM(CASE
                    WHEN sc.status = 'active'
                    THEN sc.target_amount ELSE 0
                END) as active_target,

                SUM(CASE
                    WHEN sc.status = 'active'
                    THEN sc.total_contributed ELSE 0
                END) as active_funded,

                SUM(CASE
                    WHEN sc.status = 'completed'
                    THEN 1 ELSE 0
                END) as completed_challenges
            ")
            ->groupBy(
                'sc.savings_product_id',
                'sp.name'
            )
            ->orderByDesc('active_challenges')
            ->get()
            ->map(function ($row) {

                $target = $this->money(
                    $row->active_target
                );

                $funded = $this->money(
                    $row->active_funded
                );

                return [
                    'product_id' =>
                        $row->savings_product_id,

                    'name' =>
                        $row->product_name
                        ?? 'Archived Product',

                    'enrollments' =>
                        (int) $row->enrollments,

                    'customers' =>
                        (int) $row->customers,

                    'active_challenges' =>
                        (int) $row->active_challenges,

                    'completed_challenges' =>
                        (int) $row->completed_challenges,

                    'target' => $target,

                    'funded' => $funded,

                    'progress' => $this->percentage(
                        $funded,
                        $target
                    ),
                ];
            })
            ->all();
    }

    private function money($amount): string
    {
        return bcadd(
            (string) ($amount ?? '0'),
            '0',
            2
        );
    }

    private function percentage(
        string $numerator,
        string $denominator
    ): string {

        if (bccomp($denominator, '0', 2) <= 0) {
            return '0.0';
        }

        return bcmul(
            bcdiv($numerator, $denominator, 6),
            '100',
            1
        );
    }



    public function scheduledCollectionPerformance(): array
    {
        $today = today('Africa/Accra')->toDateString();

        $result = SavingsSchedule::query()
            ->where('due_date', '<=', $today)
            ->whereHas(
                'challenge',
                fn ($query) => $query->active()
            )
            ->selectRaw('
                COALESCE(
                    SUM(expected_amount),
                    0
                ) as expected,

                COALESCE(
                    SUM(CASE
                        WHEN paid_amount < 0 THEN 0
                        WHEN paid_amount > expected_amount
                            THEN expected_amount
                        ELSE paid_amount
                    END),
                    0
                ) as funded
            ')
            ->where('expected_amount', '>', 0)
            ->toBase()
            ->first();

        $expected = $this->money($result->expected);

        $funded = $this->money($result->funded);

        return [
            'expected_to_date' => $expected,
            'funded_to_date' => $funded,

            'outstanding_to_date' => bcsub(
                $expected,
                $funded,
                2
            ),

            'collection_rate' => $this->percentage(
                $funded,
                $expected
            ),
        ];
    }




}
