<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CustomerPayoutAccount;
use App\Services\CustomerPayoutAccountService;
use App\Services\Finance\FinancialAuditService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CustomerPayoutAccountController extends Controller
{
    //
    public function index(Request $request): View
    {
        abort_unless(
            $request->user()->can(
                'customer-payout-accounts.view'
            ),
            403
        );

        $filters = $request->validate([

            'status' => [
                'nullable',
                Rule::in([
                    'pending',
                    'verified',
                    'rejected',
                    'deactivated',
                ]),
            ],

            'account_type' => [
                'nullable',
                Rule::in([
                    'mobile_money',
                    'bank',
                ]),
            ],

            'search' => [
                'nullable',
                'string',
                'max:100',
            ],

            'customer_id' => [
                'nullable',
                'integer',
                'min:1',
            ],

        ]);

        $status = $filters['status'] ?? 'pending';

        $query = CustomerPayoutAccount::query()
            ->with('user:id,name,email');

        if ($status) {

            $query->where('status', $status);
        }

        if (!empty($filters['account_type'])) {

            $query->where(
                'account_type',
                $filters['account_type']
            );
        }

        if (!empty($filters['customer_id'])) {

            $query->where(
                'user_id',
                $filters['customer_id']
            );
        }

        if (!empty($filters['search'])) {

            $search = $filters['search'];

            $query->where(function ($query) use (
                $search
            ) {

                $query->where(
                    'reference',
                    $search
                )->orWhereHas(
                    'user',
                    function ($user) use ($search) {

                        $user->where(
                            'name',
                            'like',
                            "%{$search}%"
                        )->orWhere(
                            'email',
                            'like',
                            "%{$search}%"
                        );
                    }
                );
            });
        }

        $accounts = $query
            ->latest()
            ->paginate(20)
            ->withQueryString();

        $summary = [

            'pending' => CustomerPayoutAccount::query()
                ->where('status', 'pending')
                ->count(),

            'verified' => CustomerPayoutAccount::query()
                ->verified()
                ->count(),

            'rejected' => CustomerPayoutAccount::query()
                ->where('status', 'rejected')
                ->count(),

            'deactivated' => CustomerPayoutAccount::query()
                ->where('status', 'deactivated')
                ->count(),

        ];

        return view(
            'admin.payout-accounts.index',
            compact(
                'accounts',
                'summary',
                'status'
            )
        );
    }

    public function show(
        Request $request,
        CustomerPayoutAccount $account,
        FinancialAuditService $audit
    ) {

        abort_unless(
            $request->user()->can(
                'customer-payout-accounts.verify'
            ),
            403
        );

        $account->load([
            'user.customerProfile',
            'review.reviewer',
        ]);

        $audit->record(
            $request->user(),
            'customer_payout_account.details_viewed',
            'customer_payout_account',
            $account->id,
            [
                'customer_id' => $account->user_id,
            ]
        );

        return response()
            ->view(
                'admin.payout-accounts.show',
                [
                    'account' => $account,

                    'verificationMethods' => config(
                        'payouts.verification_methods'
                    ),
                ]
            )
            ->header(
                'Cache-Control',
                'no-store, private'
            );
    }

    public function review(
        Request $request,
        CustomerPayoutAccount $account,
        CustomerPayoutAccountService $service
    ): RedirectResponse {

        $service->review(
            $account,
            $request->user(),

            $request->only([
                'decision',
                'verification_method',
                'evidence_reference',
                'notes',
                'confirm_ownership',
            ])
        );

        return redirect()
            ->route('admin.payout-accounts.index')
            ->with(
                'success',
                'The payout account review '
                . 'has been recorded successfully.'
            );
    }
    
}
