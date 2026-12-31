<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\SavingsChallenge;
use App\Models\SavingsPayoutRequest;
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
            ->where('currency', 'GHS')
            ->with([
                'challenge' => fn ($query) => $query->where('user_id', $user->id)->select('id', 'name', 'challenge_code'),
                'receipt',
            ])
            ->latest()
            ->limit(5)
            ->get();

        $recentPayouts = SavingsPayoutRequest::query()
            ->where('user_id', $user->id)
            ->where('currency', 'GHS')
            ->whereHas('challenge', fn ($query) => $query->where('user_id', $user->id))
            ->with(['challenge:id,name', 'activeDisbursement:id,savings_payout_request_id,status'])
            ->orderByDesc('requested_at')->orderByDesc('id')
            ->limit(5)->get();

        $canContribute = $user->hasRole('customer') && $user->hasVerifiedEmail()
            && $user->is_active && !$user->must_change_password
            && $user->account_status === 'approved'
            && $user->customerProfile?->kyc_status === 'verified';

        $verifiedByChallenge = $summary['verified_by_challenge'];
        $pendingByChallenge = $summary['pending_by_challenge'];

        return view('customer.dashboard', compact(
            'summary',
            'challenges',
            'recentPayments', 'recentPayouts', 'canContribute',
            'verifiedByChallenge', 'pendingByChallenge'
        ));
    }
}
