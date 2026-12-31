<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\PaymentDestination;
use App\Models\SavingsChallenge;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Services\ManualPaymentSubmissionService;


class PaymentController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'status' => [
                'nullable',
                Rule::in([
                    'pending',
                    'approved',
                    'rejected',
                ]),
            ],
            'search' => [
                'nullable',
                'string',
                'max:120',
            ],
        ]);

        $payments = Payment::query()
            ->where('user_id', $request->user()->id)
            ->with([
                'challenge:id,name,challenge_code',
                'receipt',
            ])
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
                            'payment_code',
                            'like',
                            '%' . $search . '%'
                        )->orWhere(
                            'transaction_reference',
                            'like',
                            '%' . $search . '%'
                        );

                    });
                }
            )
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $summary = Payment::query()
            ->where('user_id', $request->user()->id)
            ->where('currency', 'GHS')
            ->selectRaw('status, COUNT(*) AS payment_count')
            ->selectRaw('SUM(amount) AS total_amount')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        return view('customer.payments.index', compact(
            'payments',
            'summary'
        ));
    }

    public function create(
        Request $request,
        SavingsChallenge $challenge,
        ManualPaymentSubmissionService $service
    ) {
        $this->assertChallengeOwnership(
            $request,
            $challenge
        );

        $service->assertChallengeEligibility($challenge);

        $contribution = $service->contributionSummary(
            $challenge
        );

        $destinations = PaymentDestination::query()
            ->availableForCollection()
            ->orderBy('provider')
            ->get();

        return view('customer.payments.create', compact(
            'challenge',
            'destinations',
            'contribution'
        ));
    }

    public function store(
        Request $request,
        SavingsChallenge $challenge,
        ManualPaymentSubmissionService $service
    ) {
        $payment = $service->submit($request, $challenge);

        return redirect()
            ->route('customer.payments.index')
            ->with('success', 'Payment ' . $payment->payment_code
                . ' submitted successfully for verification. Your savings balance will update after approval.');
    }

    private function assertChallengeOwnership(Request $request, SavingsChallenge $challenge): void
    {
        abort_unless((int) $challenge->user_id === (int) $request->user()->id, 404);
    }
}
