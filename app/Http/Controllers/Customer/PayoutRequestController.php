<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\SavingsChallenge;
use App\Models\SavingsPayoutRequest;
use App\Services\Savings\SavingsPayoutEligibilityService;
use App\Services\Savings\SavingsPayoutRequestService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PayoutRequestController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'status' => [
                'nullable',
                Rule::in(array_column(
                    \App\Enums\SavingsPayoutStatus::cases(),
                    'value'
                )),
            ],
        ]);

        $customer = $request->user();

        $payouts = $customer->payoutRequests()
            ->with('challenge')
            ->when(
                $validated['status'] ?? null,
                fn ($query, $status) =>
                    $query->where('status', $status)
            )
            ->latest('requested_at')
            ->paginate(15)
            ->withQueryString();

        $challenges = $customer->savingsChallenges()
            ->where('status', 'completed')
            ->whereDoesntHave('blockingPayoutRequest')
            ->whereHas('maturity', function ($query) {

                $query->whereNotNull('confirmed_at')
                    ->whereDate(
                        'maturity_date',
                        '<',
                        today('Africa/Accra')->toDateString()
                    );
            })
            ->with('maturity')
            ->paginate(10, ['*'], 'challenge_page')
            ->withQueryString();

        return response()
            ->view(
                'customer.payouts.index',
                compact('payouts', 'challenges')
            )
            ->header(
                'Cache-Control',
                'private, no-store'
            );
    }

    public function create(
        Request $request,
        SavingsChallenge $challenge,
        SavingsPayoutEligibilityService $eligibility
    ) {

        $this->assertOwnership($request, $challenge);

        abort_unless(
            config('payouts.requests_enabled'),
            503
        );

        $assessment = $eligibility->assess($challenge);

        $blockingPayout = $challenge
            ->blockingPayoutRequest()
            ->first();

        if ($blockingPayout) {

            return redirect()->route(
                'customer.payouts.show',
                $blockingPayout
            );
        }

        $accounts = $request->user()
            ->payoutAccounts()
            ->where('status', 'verified')
            ->where('currency', 'GHS')
            ->orderByDesc('is_default')
            ->get();

        return response()
            ->view(
                'customer.payouts.create',
                compact(
                    'challenge',
                    'assessment',
                    'accounts'
                )
            )
            ->header(
                'Cache-Control',
                'private, no-store'
            );
    }

    public function preview(
        Request $request,
        SavingsChallenge $challenge,
        SavingsPayoutEligibilityService $eligibility,
        SavingsPayoutRequestService $service
    ) {

        $this->assertOwnership($request, $challenge);

        abort_unless(
            config('payouts.requests_enabled'),
            503
        );

        $validated = $request->validate([
            'payout_account_id' => [
                'required',
                'integer',
            ],
        ]);

        $account = $request->user()
            ->payoutAccounts()
            ->findOrFail(
                $validated['payout_account_id']
            );

        $service->assertPayoutAccount(
            $request->user(),
            $account
        );

        $assessment = $eligibility->assess($challenge);

        if (
            !$assessment['eligible']
            || $challenge->blockingPayoutRequest()->exists()
        ) {
            throw ValidationException::withMessages([
                'payout' =>
                    'This challenge is not currently available for payout.',
            ]);
        }

        $maturity = $challenge->maturity()
            ->firstOrFail();

        $token = (string) Str::uuid();

        $preview = [
            'token' => $token,

            'customer_id' => $request->user()->id,

            'challenge_id' => $challenge->id,

            'maturity_id' => $maturity->id,

            'payout_account_id' => $account->id,

            'account_fingerprint' =>
                $account->account_fingerprint,

            'currency' => 'GHS',

            'gross_amount' =>
                $assessment['ledger_balance'],

            'deduction_amount' => '0.00',

            'net_amount' =>
                $assessment['ledger_balance'],

            'expires_at' => now()->addSeconds(
                config(
                    'payouts.request_preview_lifetime',
                    600
                )
            )->timestamp,
        ];

        // Keep one active preview per customer session.

        $request->session()->put(
            'savings_payout_preview',
            $preview
        );

        return response()
            ->view(
                'customer.payouts.preview',
                compact(
                    'challenge',
                    'account',
                    'preview'
                )
            )
            ->header(
                'Cache-Control',
                'private, no-store'
            );
    }

    public function store(
        Request $request,
        SavingsChallenge $challenge,
        SavingsPayoutRequestService $service
    ) {

        $this->assertOwnership($request, $challenge);

        $validated = $request->validate([
            'token' => ['required', 'uuid'],

            'authorize_payout' => [
                'required',
                'accepted',
            ],
        ]);

        $preview = $request->session()->get(
            'savings_payout_preview'
        );

        if (
            !$preview
            || !hash_equals(
                $preview['token'],
                $validated['token']
            )
        ) {

            // Recover an already-created request when
            // the customer retries after a lost response.

            $existing = $request->user()
                ->payoutRequests()
                ->where(
                    'request_token',
                    $validated['token']
                )
                ->where(
                    'savings_challenge_id',
                    $challenge->id
                )
                ->first();

            if ($existing) {

                return redirect()->route(
                    'customer.payouts.show',
                    $existing
                );
            }

            return redirect()
                ->route(
                    'customer.payouts.create',
                    $challenge
                )
                ->withErrors([
                    'payout' =>
                        'Please generate a new payout preview.',
                ]);
        }

        $payout = $service->create(
            $request->user(),
            $challenge,
            $preview
        );

        $request->session()->forget(
            'savings_payout_preview'
        );

        return redirect()
            ->route(
                'customer.payouts.show',
                $payout
            )
            ->with(
                'success',
                'Your payout request has been submitted.'
            );
    }

    public function show(
        Request $request,
        SavingsPayoutRequest $payout
    ) {

        abort_unless(
            (int) $payout->user_id
                === (int) $request->user()->id,
            404
        );

        $payout->load([
            'challenge',
            'events' => fn ($query) =>
                $query->orderBy('id'),
        ]);

        return response()
            ->view(
                'customer.payouts.show',
                compact('payout')
            )
            ->header(
                'Cache-Control',
                'private, no-store'
            );
    }

    public function cancel(
        Request $request,
        SavingsPayoutRequest $payout,
        SavingsPayoutRequestService $service
    ) {

        $request->validate([
            'confirm_cancellation' => [
                'required',
                'accepted',
            ],
        ]);

        $service->cancel(
            $request->user(),
            $payout
        );

        return redirect()
            ->route(
                'customer.payouts.show',
                $payout
            )
            ->with(
                'success',
                'Your payout request has been cancelled.'
            );
    }

    private function assertOwnership(
        Request $request,
        SavingsChallenge $challenge
    ): void {

        abort_unless(
            (int) $challenge->user_id
                === (int) $request->user()->id,
            404
        );
    }
}
