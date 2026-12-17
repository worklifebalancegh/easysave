<?php

namespace App\Services\Admin;

use App\Models\Payment;
use App\Models\SavingsChallenge;
use App\Models\User;
use App\Services\Finance\CustomerLiabilityService;

class CustomerOverviewService
{
    public function __construct(
        private CustomerLiabilityService $liabilities
    ) {}

    public function get(
        User $actor,
        User $customer,
        string $tab = 'overview'
    ): array {

        abort_unless(
            $actor->hasRole('admin')
            && $actor->can('customers.view'),
            403
        );

        abort_unless(
            $customer->hasRole('customer')
            && !$customer->hasRole('admin'),
            404
        );

        $tabs = [
            'overview' => 'Overview',
            'services' => 'Customer Services',
        ];

        if ($actor->can('savings-challenges.view')) {
            $tabs['savings'] = 'Savings';
        }

        if ($actor->can('payments.view')) {
            $tabs['payments'] = 'Payments';
        }

        if ($actor->can('customers.history.view')) {
            $tabs['history'] = 'Account History';
        }

        abort_unless(array_key_exists($tab, $tabs), 403);

        $customer->load([
            'customerProfile:id,user_id,occupation,city,region,kyc_status',
        ]);

        $data = [
            'tabs' => $tabs,
            'tab' => $tab,
            'liability' => null,
            'savingsSummary' => null,
            'paymentSummary' => null,
            'challenges' => null,
            'payments' => null,
            'lastContribution' => null,
        ];

        /*
        |--------------------------------------------------------------------------
        | Customer Savings Liability
        |--------------------------------------------------------------------------
        */

        if (
            $tab === 'overview'
            && $actor->can('finance.customer-balances.view')
        ) {
            $data['liability'] = $this->liabilities->balance(
                $customer->id
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Savings Portfolio
        |--------------------------------------------------------------------------
        */

        if (
            in_array($tab, ['overview', 'savings'], true)
            && $actor->can('savings-challenges.view')
        ) {

            $query = SavingsChallenge::query()
                ->where('user_id', $customer->id);

            $data['savingsSummary'] = [
                'total' => (clone $query)->count(),

                'active' => (clone $query)
                    ->where('status', 'active')
                    ->count(),

                'pending' => (clone $query)
                    ->where('status', 'pending')
                    ->count(),

                'pending_payment' => (clone $query)
                    ->where('status', 'pending_payment')
                    ->count(),

                'completed' => (clone $query)
                    ->where('status', 'completed')
                    ->count(),
            ];

            if ($tab === 'savings') {

                $data['challenges'] = (clone $query)
                    ->with('product')
                    ->withExists([
                        'acceptance as has_accepted_agreement' =>
                            fn ($q) => $q->where(
                                'user_id',
                                $customer->id
                            ),
                    ])
                    ->withCount([
                        'schedules as overdue_installments_count' =>
                            function ($schedule) {

                                $schedule
                                    ->where(
                                        'due_date',
                                        '<',
                                        today('Africa/Accra')
                                            ->toDateString()
                                    )
                                    ->whereColumn(
                                        'paid_amount',
                                        '<',
                                        'expected_amount'
                                    );
                            },
                    ])
                    ->latest('id')
                    ->paginate(15)
                    ->withQueryString();
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Payment History
        |--------------------------------------------------------------------------
        */

        if (
            in_array($tab, ['overview', 'payments'], true)
            && $actor->can('payments.view')
        ) {

            $query = Payment::query()
                ->where('user_id', $customer->id)
                ->where('currency', 'GHS');

            $data['paymentSummary'] = [
                'approved' => (clone $query)
                    ->where('status', 'approved')
                    ->count(),

                'pending' => (clone $query)
                    ->where('status', 'pending')
                    ->count(),

                'rejected' => (clone $query)
                    ->where('status', 'rejected')
                    ->count(),

                'pending_amount' => bcadd(
                    (string) (clone $query)
                        ->where('status', 'pending')
                        ->sum('amount'),
                    '0',
                    2
                ),
            ];

            $data['lastContribution'] = (clone $query)
                ->where('status', 'approved')
                ->whereNotNull('verified_at')
                ->max('verified_at');

            if ($tab === 'payments') {

                $data['payments'] = (clone $query)
                    ->with([
                        'challenge' => fn ($q) =>
                            $q->where('user_id', $customer->id),
                    ])
                    ->latest('submitted_at')
                    ->latest('id')
                    ->paginate(20)
                    ->withQueryString();
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Account History
        |--------------------------------------------------------------------------
        */

        $data['accountHistory'] = null;

        if ($tab === 'history') {

            abort_unless(
                $actor->can('customers.history.view'),
                403
            );

            $data['accountHistory'] = $customer
                ->accountReviews()
                ->with('reviewer:id,name')
                ->latest('id')
                ->paginate(20)
                ->withQueryString();
        }

        return $data;
    }
}
