<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\CustomerPayoutAccount;
use App\Services\CustomerPayoutAccountService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class PayoutAccountController extends Controller
{
    //
    public function index(Request $request): View
    {
        $customer = $request->user();

        $accounts = $customer
            ->payoutAccounts()
            ->orderByDesc('is_default')
            ->latest()
            ->paginate(10);

        $summary = [

            'verified' => $customer
                ->payoutAccounts()
                ->verified()
                ->count(),

            'pending' => $customer
                ->payoutAccounts()
                ->where('status', 'pending')
                ->count(),

            'registered' => $customer
                ->payoutAccounts()
                ->nonDeactivated()
                ->count(),

            'default' => $customer
                ->defaultPayoutAccount()
                ->first(),

        ];

        $canManage =

            $customer->is_active

            && $customer->account_status === 'approved'

            && $customer->customerProfile?->kyc_status
                === 'verified'

            && !$customer->customerProfile
                ->correctionRequests()
                ->where('status', 'pending')
                ->exists();

        return view(
            'customer.account.payout-accounts.index',
            compact(
                'accounts',
                'summary',
                'canManage'
            )
        );
    }

    public function create(): View
    {
        return view(
            'customer.account.payout-accounts.create',
            [
                'mobileMoneyProviders' =>
                    config('payouts.mobile_money_providers'),

                'banks' => config('payouts.banks'),
            ]
        );
    }

    public function store(
        Request $request,
        CustomerPayoutAccountService $service
    ): RedirectResponse {

        $service->register(
            $request->user(),

            $request->only([
                'account_type',
                'provider_code',
                'account_holder_name',
                'account_identifier',
                'branch_name',
                'confirm_ownership',
            ])
        );

        return redirect()
            ->route('customer.payout-accounts.index')
            ->with(
                'success',
                'Your payout account has been registered '
                . 'and is awaiting verification.'
            );
    }

    public function setDefault(
        Request $request,
        CustomerPayoutAccount $account,
        CustomerPayoutAccountService $service
    ): RedirectResponse {

        abort_unless(
            (int) $account->user_id
                === (int) $request->user()->id,
            404
        );

        $request->validate([
            'confirm_default' => [
                'required',
                'accepted',
            ],
        ]);

        $service->setDefault(
            $request->user(),
            $account
        );

        return back()->with(
            'success',
            'Your default payout account has been updated.'
        );
    }

    public function deactivate(
        Request $request,
        CustomerPayoutAccount $account,
        CustomerPayoutAccountService $service
    ): RedirectResponse {

        abort_unless(
            (int) $account->user_id
                === (int) $request->user()->id,
            404
        );

        $request->validate([
            'confirm_deactivation' => [
                'required',
                'accepted',
            ],
        ]);

        $service->deactivate(
            $request->user(),
            $account
        );

        return back()->with(
            'success',
            'Your payout account has been deactivated.'
        );
    }

}
