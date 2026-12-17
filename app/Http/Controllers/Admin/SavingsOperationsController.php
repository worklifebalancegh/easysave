<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SavingsChallenge;
use App\Services\Admin\SavingsOperationsService;
use App\Services\Admin\SavingsMonitoringService;

class SavingsOperationsController extends Controller
{
    public function index(
        SavingsOperationsService $operations,
        SavingsMonitoringService $monitoring
    ) {

        $summary = $operations->overview();

        $summary['exceptions'] = $monitoring
            ->applyExceptionFilter(
                SavingsChallenge::query()
            )
            ->count();


        $summary['allocation_exceptions'] = null;

        if (auth()->user()->can('payments.view')) {

            $summary['allocation_exceptions'] =
                \Illuminate\Support\Facades\DB::query()
                    ->fromSub(
                        $monitoring->allocationExceptions(),
                        'allocation_exceptions'
                    )
                    ->count();
        }

        $summary['collection'] = $operations->scheduledCollectionPerformance();

        return response()
            ->view(
                'admin.savings-operations.index',
                compact('summary')
            )
            ->header(
                'Cache-Control',
                'private, no-store'
            );
    }
}
