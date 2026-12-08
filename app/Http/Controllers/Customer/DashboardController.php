<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\SavingsChallenge;
use App\Services\Dashboard\CustomerSavingsDashboardService;
use App\Enums\SavingsChallengeStatus as Status;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(
        Request $request,
        CustomerSavingsDashboardService $dashboardService
    ) {
        $user = $request->user();

        $summary = $dashboardService->summary($user);

        $challenges = SavingsChallenge::query()
            ->where('user_id', $user->id)
            ->whereIn('status', [
                Status::Pending->value,
                Status::PendingPayment->value,
                Status::Active->value,
                Status::Completed->value,
                Status::Suspended->value,
            ])
            ->withCount('schedules')
            ->orderByRaw("
                CASE status
                    WHEN 'active' THEN 1
                    WHEN 'pending_payment' THEN 2
                    WHEN 'pending' THEN 3
                    WHEN 'suspended' THEN 4
                    WHEN 'completed' THEN 5
                    ELSE 6
                END
            ")
            ->latest('created_at')
            ->limit(6)
            ->get();

        $recentPayments = Payment::query()
            ->where('user_id', $user->id)
            ->with([
                'challenge:id,name,challenge_code',
                'receipt',
            ])
            ->latest()
            ->limit(5)
            ->get();

        return view('customer.dashboard', compact(
            'summary',
            'challenges',
            'recentPayments'
        ));
    }
}
