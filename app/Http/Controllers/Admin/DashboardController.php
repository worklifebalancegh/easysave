<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\OperationalDashboardService;
use App\Services\Admin\ManagementReportCsv;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DashboardController extends Controller
{
    public function index(
        Request $request,
        OperationalDashboardService $service
    ) {

        $today = CarbonImmutable::today('Africa/Accra');

        $validated = $request->validate([
            'period' => [
                'nullable',
                Rule::in([
                    'today',
                    '7_days',
                    '30_days',
                    'this_month',
                    'this_year',
                    'custom',
                ]),
            ],

            'group' => ['nullable', Rule::in(['auto', 'day', 'week', 'month'])],
            'export' => ['nullable', Rule::in(['csv'])],

            'from' => [
                'nullable',
                'required_if:period,custom',
                'date_format:Y-m-d',
                'before_or_equal:' . $today->toDateString(),
            ],

            'to' => [
                'nullable',
                'required_if:period,custom',
                'date_format:Y-m-d',
                'after_or_equal:from',
                'before_or_equal:' . $today->toDateString(),
            ],
        ]);

        $period = $validated['period'] ?? '7_days';

        $from = match ($period) {

            'today' => $today,

            '7_days' => $today->subDays(6),

            '30_days' => $today->subDays(29),

            'this_month' => $today->startOfMonth(),

            'this_year' => $today->startOfYear(),

            'custom' => CarbonImmutable::parse(
                $validated['from'],
                'Africa/Accra'
            ),

            default => $today->subDays(6),
        };

        $to = $period === 'custom'
            ? CarbonImmutable::parse(
                $validated['to'],
                'Africa/Accra'
            )
            : $today;

        if ($from->diffInDays($to) > 365) {

            throw ValidationException::withMessages([
                'from' => 'Select a reporting period of '
                    . 'no more than 366 calendar days.',
            ]);
        }

        $group = $validated['group'] ?? 'auto';

        $dashboard = $service->overview(
            $request->user(),
            $from,
            $to,
            $group
        );

        $generatedAt = now('Africa/Accra');
        if (($validated['export'] ?? null) === 'csv') {
            return app(ManagementReportCsv::class)->download($dashboard, $from, $to, $generatedAt);
        }

        return response()
            ->view('admin.dashboard', [
                'dashboard' => $dashboard,
                'period' => $period,
                'from' => $from,
                'to' => $to,
                'generatedAt' => $generatedAt,
                'group' => $group,
            ])
            ->header('Cache-Control', 'private, no-store');
    }
}
