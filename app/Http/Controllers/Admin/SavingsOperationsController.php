<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SavingsChallenge;
use App\Models\SavingsProduct;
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

        $actor = auth()->user();
        $summary['maturity_review'] = $actor->can('savings-maturity.view')
            ? $monitoring->applyMonitor(SavingsChallenge::query(), 'maturity_review', $summary['as_of'])->count()
            : null;
        $summary['matured_no_payout'] = $actor->can('savings-maturity.view') && $actor->can('savings-payouts.view')
            ? $monitoring->applyMonitor(SavingsChallenge::query(), 'matured_no_payout', $summary['as_of'])->count()
            : null;
        $summary['product_readiness'] = $actor->can('savings-products.manage') ? [
            'available' => SavingsProduct::query()->availableForEnrollment()->count(),
            'active_without_agreement' => SavingsProduct::query()
                ->where('status', 'active')->whereDoesntHave('publishedAgreement')->count(),
        ] : null;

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
