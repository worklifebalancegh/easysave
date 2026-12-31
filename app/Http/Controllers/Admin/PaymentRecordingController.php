<?php

namespace App\Http\Controllers\Admin;

use App\Enums\SavingsChallengeStatus;
use App\Http\Controllers\Controller;
use App\Models\PaymentDestination;
use App\Models\SavingsChallenge;
use App\Services\ManualPaymentSubmissionService;
use Illuminate\Http\Request;

class PaymentRecordingController extends Controller
{
    public function index(Request $request, ManualPaymentSubmissionService $service)
    {
        $service->assertRecorder($request->user());
        $data = $request->validate(['search' => ['nullable', 'string', 'min:2', 'max:120']]);
        $search = trim($data['search'] ?? '');
        $nameSearch = '%' . addcslashes($search, '%_\\') . '%';

        // Search first: avoid exposing the entire customer directory to a recorder.
        $challenges = null;
        if ($search !== '') {
            $challenges = SavingsChallenge::query()
                ->whereIn('status', [SavingsChallengeStatus::PendingPayment->value, SavingsChallengeStatus::Active->value])
                ->whereHas('user', function ($query) {
                    $query->role('customer')->where('is_active', true)
                        ->where('account_status', 'approved')->whereNotNull('email_verified_at')
                        ->whereHas('customerProfile', fn ($profile) => $profile->where('kyc_status', 'verified'));
                })
                ->where(function ($query) use ($search, $nameSearch) {
                    $query->where('challenge_code', $search)
                        ->orWhereHas('user', fn ($user) => $user->where(function ($q) use ($search, $nameSearch) {
                            $q->where('name', 'like', $nameSearch)
                                ->orWhere('email', $search)->orWhere('phone', $search);
                        }));
                })
                ->with('user:id,name,email,phone')
                ->orderByDesc('id')->paginate(15)->withQueryString();
        }

        return response()->view('admin.payments.record-search', compact('search', 'challenges'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function create(Request $request, SavingsChallenge $challenge, ManualPaymentSubmissionService $service)
    {
        $service->assertRecorder($request->user());
        $customer = $service->assertCustomer($challenge, false);
        $service->assertChallengeEligibility($challenge);
        $contribution = $service->contributionSummary($challenge);
        $destinations = PaymentDestination::query()->availableForCollection()->orderBy('provider')->get();

        return response()->view('admin.payments.record-create', compact('customer', 'challenge', 'contribution', 'destinations'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, SavingsChallenge $challenge, ManualPaymentSubmissionService $service)
    {
        $payment = $service->submit($request, $challenge, true);

        return redirect()->route('admin.payments.show', $payment)
            ->with('success', 'Payment ' . $payment->payment_code . ' recorded on behalf of the customer. It is pending verification and has not been credited to savings.');
    }
}
