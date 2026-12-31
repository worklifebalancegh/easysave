<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\SavingsChallenge;
use App\Models\SavingsProduct;
use App\Services\SavingsChallengeService;
use App\Services\SavingsScheduleService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use App\Enums\SavingsChallengeStatus as Status;
use App\Models\Payment;
use App\Services\Dashboard\CustomerSavingsDashboardService;
use App\Services\Finance\CustomerLiabilityService;
use Illuminate\Validation\Rule;

class SavingsChallengeController extends Controller
{
    //

    public function index(Request $request)
    {
        $filters = $request->validate([
            'frequency' => [
                'nullable',
                'in:weekly,monthly,daily',
            ],

            'amount_rule' => [
                'nullable',
                'in:fixed,incremental',
            ],

            'start_rule' => [
                'nullable',
                'in:calendar_year,calendar_month,flexible',
            ],
        ]);

        $products = SavingsProduct::query()
            ->availableForEnrollment()
            ->when(
                !empty($filters['frequency']),
                fn ($query) => $query->where(
                    'frequency',
                    $filters['frequency']
                )
            )
            ->when(
                !empty($filters['amount_rule']),
                fn ($query) => $query->where(
                    'amount_rule',
                    $filters['amount_rule']
                )
            )
            ->when(
                !empty($filters['start_rule']),
                fn ($query) => $query->where(
                    'start_rule',
                    $filters['start_rule']
                )
            )
            ->orderByRaw("
                CASE frequency
                    WHEN 'weekly' THEN 1
                    WHEN 'monthly' THEN 2
                    WHEN 'daily' THEN 3
                    ELSE 4
                END
            ")
            ->orderBy('name')
            ->get();

        $productCounts = SavingsProduct::query()
            ->availableForEnrollment()
            ->selectRaw('frequency, COUNT(*) AS total')
            ->groupBy('frequency')
            ->pluck('total', 'frequency');

        return view(
            'customer.savings-products.index',
            compact(
                'products',
                'productCounts',
                'filters'
            )
        );
    }



    public function create(SavingsProduct $product)
    {
        $product = SavingsProduct::query()
            ->availableForEnrollment()
            ->with('publishedAgreement')
            ->findOrFail($product->id);

        $today = \Carbon\CarbonImmutable::today(
            'Africa/Accra'
        );

        $defaultStartDate = match ($product->start_rule) {

            'calendar_year' =>
                $today->equalTo($today->startOfYear())
                    ? $today
                    : $today->addYear()->startOfYear(),

            'calendar_month' =>
                $today->equalTo($today->startOfMonth())
                    ? $today
                    : $today->addMonthNoOverflow()->startOfMonth(),

            default => $today,
        };

        // A fixed 30-day calendar-month product cannot
        // start in February under the current schedule rules.

        if (
            $product->start_rule === 'calendar_month'
            && $product->frequency === 'daily'
            && $product->periods === 30
            && $defaultStartDate->daysInMonth < 30
        ) {
            $defaultStartDate = $defaultStartDate
                ->addMonthNoOverflow()
                ->startOfMonth();
        }

        $defaultStartDate = $defaultStartDate->toDateString();

        return view(
            'customer.savings-challenges.create',
            compact('product', 'defaultStartDate')
        );
    }



    public function mySavings(Request $request, CustomerSavingsDashboardService $dashboardService)
    {
        $statuses = array_map(
            fn (Status $status) => $status->value,
            Status::cases()
        );

        $filters = $request->validate([
            'status' => [
                'nullable',
                Rule::in($statuses),
            ],
            'search' => [
                'nullable',
                'string',
                'max:100',
            ],
        ]);

        $challenges = $request->user()
            ->savingsChallenges()
            ->with('product')
            ->withCount('schedules')
            ->when(
                !empty($filters['status']),
                fn ($query) => $query->where(
                    'status',
                    $filters['status']
                )
            )
            ->when(
                !empty($filters['search']),
                function ($query) use ($filters) {

                    $search = $filters['search'];

                    $query->where(function ($query) use ($search) {

                        $query->where(
                            'name',
                            'like',
                            '%' . $search . '%'
                        )->orWhere(
                            'challenge_code',
                            'like',
                            '%' . $search . '%'
                        );

                    });
                }
            )
            ->latest()
            ->paginate(12)
            ->withQueryString();

        $user = $request->user();
        $ids = $challenges->getCollection()->modelKeys();
        $verifiedByChallenge = $dashboardService->verifiedByChallenge($user, $ids);
        $pendingByChallenge = $dashboardService->pendingByChallenge($user, $ids);
        $canContribute = $user->hasRole('customer') && $user->hasVerifiedEmail()
            && $user->is_active && !$user->must_change_password
            && $user->account_status === 'approved'
            && $user->customerProfile?->kyc_status === 'verified';

        return view(
            'customer.savings-challenges.index',
            compact('challenges', 'statuses', 'verifiedByChallenge', 'pendingByChallenge', 'canContribute')
        );
    }


    public function show(
        Request $request,
        SavingsChallenge $challenge,
        CustomerSavingsDashboardService $dashboardService,
        CustomerLiabilityService $liabilityService
    ) {
        $user = $request->user();

        abort_unless(
            (int) $challenge->user_id === (int) $user->id,
            404
        );

        $challenge->load('product');
        $challenge->loadMissing('acceptance');
        //$challenge->loadMissing('maturity');
        $challenge->loadMissing([
            'maturity',
            'blockingPayoutRequest',
        ]);

        $verifiedAmount = $dashboardService
            ->verifiedContributions(
                $user,
                $challenge->id
            );

        $savingsBalance = $liabilityService->balance(
            $user->id,
            $challenge->id
        );

        $progress = $dashboardService->progress(
            $verifiedAmount,
            (string) $challenge->target_amount
        );

        $remainingAmount = $dashboardService->remaining(
            (string) $challenge->target_amount,
            $verifiedAmount
        );

        $pendingPayments = Payment::query()
            ->where('user_id', $user->id)
            ->where('savings_challenge_id', $challenge->id)
            ->where('currency', 'GHS')
            ->where('status', 'pending')
            ->latest()
            ->get();

        $pendingAmount = '0.00';

        foreach ($pendingPayments as $payment) {

            $pendingAmount = bcadd(
                $pendingAmount,
                (string) $payment->amount,
                2
            );
        }

        $schedules = $challenge->schedules()
            ->orderBy('period_number')
            ->paginate(20, ['*'], 'schedule_page')
            ->withQueryString();

        $recentPayments = Payment::query()
            ->where('user_id', $user->id)
            ->where('savings_challenge_id', $challenge->id)
            ->with([
                'challenge:id,name,challenge_code',
                'receipt',
            ])
            ->latest()
            ->limit(5)
            ->get();

        return view('customer.savings-challenges.show', compact(
            'challenge',
            'verifiedAmount',
            'savingsBalance',
            'progress',
            'remainingAmount',
            'pendingPayments',
            'pendingAmount',
            'schedules',
            'recentPayments'
        ));
    }



}
