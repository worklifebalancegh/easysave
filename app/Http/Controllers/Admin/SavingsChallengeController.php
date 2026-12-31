<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\SavingsChallenge;
use App\Services\SavingsActivationService;
use Illuminate\Validation\Rule;
use App\Enums\SavingsChallengeStatus;
use App\Models\SavingsProduct;
use App\Services\Admin\SavingsMonitoringService;
use Illuminate\Support\Facades\DB;
use App\Services\Savings\ManualSavingsCompletionService;

class SavingsChallengeController extends Controller
{
    //

    public function index(
        Request $request,
        SavingsMonitoringService $monitoring
    ) {

        $filters = $request->validate([

            'status' => [
                'nullable',
                Rule::enum(SavingsChallengeStatus::class),
            ],

            'product_id' => [
                'nullable',
                'integer',
                'exists:savings_products,id',
            ],

            'customer_id' => [
                'nullable',
                'integer',
                'exists:users,id',
            ],

            'search' => [
                'nullable',
                'string',
                'max:150',
            ],

            'monitor' => [
                'nullable',
                Rule::in(array_keys(SavingsMonitoringService::MONITORS)),
            ],

            'sort' => [
                'nullable',
                Rule::in([
                    'newest',
                    'oldest',
                    'ending',
                    'target',
                ]),
            ],
        ]);

        // The admin route already requires savings-challenges.view.
        // Maturity and payout monitoring also require their existing permissions.
        $monitor = $filters['monitor'] ?? 'all';
        if (in_array($monitor, ['maturity_review', 'matured_no_payout'], true)) {
            abort_unless($request->user()->can('savings-maturity.view'), 403);
        }
        if ($monitor === 'matured_no_payout') {
            abort_unless($request->user()->can('savings-payouts.view'), 403);
        }

        $challenges = $monitoring
            ->query($filters, $request->user()->can('savings-maturity.view'))
            ->paginate(20)
            ->withQueryString();

        $products = SavingsProduct::withTrashed()
            ->orderBy('name')
            ->get(['id', 'name', 'code']);

        return response()
            ->view(
                'admin.savings-challenges.index',
                compact(
                    'challenges',
                    'products',
                    'filters'
                )
            )
            ->header(
                'Cache-Control',
                'private, no-store'
            );
    }



    public function show(
        Request $request,
        SavingsChallenge $challenge,
        SavingsMonitoringService $monitoring
    ) {

        $challenge->load([
            'user:id,name,email,phone',
            'product',
            'acceptance.agreement',
            'schedules' => fn ($q) =>
                $q->orderBy('period_number'),
        ]);

        //$challenge->loadMissing('maturity');

        $monitor = $monitoring
            ->challengeSummary($challenge);

        $allocations = null;

        if ($request->user()->can('payments.view')) {

            $allocations = DB::table(
                'contribution_allocations as ca'
            )
                ->join(
                    'payments as p',
                    'p.id',
                    '=',
                    'ca.payment_id'
                )
                ->join(
                    'savings_schedules as ss',
                    'ss.id',
                    '=',
                    'ca.savings_schedule_id'
                )
                ->where(
                    'ss.savings_challenge_id',
                    $challenge->id
                )
                ->where(
                    'p.savings_challenge_id',
                    $challenge->id
                )
                ->where(
                    'p.user_id',
                    $challenge->user_id
                )
                ->where('p.status', 'approved')
                ->where('p.currency', 'GHS')
                ->select([
                    'ca.id',
                    'ca.amount',
                    'ca.created_at',
                    'p.id as payment_id',
                    'p.payment_code',
                    'ss.period_number',
                    'ss.due_date',
                ])
                ->orderByDesc('ca.id')
                ->paginate(
                    20,
                    ['*'],
                    'allocations_page'
                )
                ->withQueryString();
        }

        $completionAssessment = null;

        if (
            config('savings.manual_completion_enabled')
            && request()->user()->can('savings-challenges.complete')
            && $challenge->status === SavingsChallengeStatus::Active
        ) {

            $completionAssessment = app(
                ManualSavingsCompletionService::class
            )->assess($challenge);

        }

        return response()
            ->view(
                'admin.savings-challenges.show',
                compact(
                    'challenge',
                    'monitor',
                    'allocations',
                    'completionAssessment'
                )
            )
            ->header(
                'Cache-Control',
                'private, no-store'
            );
    }


    // public function activate(
    //     SavingsChallenge $challenge,
    //     SavingsActivationService $service
    // ) {
    //     $service->activate($challenge, auth()->user());
    //
    //     return back()->with(
    //         'success',
    //         'Savings challenge activated successfully.'
    //     );
    // }

    public function activate(
          Request $request,
          SavingsChallenge $challenge,
          SavingsActivationService $service
      ) {
          $service->approveEnrollment($challenge, $request->user());

          return back()->with(
              'success',
              'Savings challenge enrollment approved. Awaiting initial payment.'
          );
      }


    public function reject(
        Request $request,
        SavingsChallenge $challenge,
        SavingsActivationService $service
    ) {
        $data = $request->validate([
            'reason' => [
                'required',
                'string',
                'min:10',
                'max:1000',
            ],
        ]);

        $service->reject(
            $challenge,
            $request->user(),
            $data['reason']
        );

        return back()->with(
            'success',
            'Savings challenge rejected.'
        );
    }

}
