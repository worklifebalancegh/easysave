<?php

namespace App\Services\Admin;

use App\Models\AdminAuditLog;
use App\Models\Payment;
use App\Models\SavingsChallenge;
use App\Models\SavingsPayoutRequest;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\Dashboard\CustomerSavingsDashboardService;
use App\Services\Finance\CustomerLiabilityService;

class CustomerOverviewService
{
    public function __construct(
        private CustomerLiabilityService $liabilities,
        private CustomerSavingsDashboardService $dashboard
    ) {}

    public function get(User $actor, User $customer, string $tab = 'overview', array $filters = []): array
    {
        abort_unless(($actor->hasRole('admin') || \App\Support\StaffAccess::isOperator($actor)) && $actor->can('customers.view')
            && $actor->is_active && $actor->hasVerifiedEmail() && !$actor->must_change_password, 403);
        abort_unless($customer->hasRole('customer') && !$customer->hasRole('admin'), 404);

        $tabs = ['overview' => 'Overview'];
        foreach ([
            'savings' => ['Savings', 'savings-challenges.view'],
            'payments' => ['Payments', 'payments.view'],
            'payouts' => ['Payouts', 'savings-payouts.view'],
            'support' => ['Support', 'support.tickets.view'],
            'history' => ['Account History', 'customers.history.view'],
            'audit' => ['Audit Activity', 'audit-logs.view'],
        ] as $key => [$label, $permission]) {
            if ($actor->can($permission)) {
                $tabs[$key] = $label;
            }
        }
        $tabs['services'] = 'Customer Services';

        // Deny a crafted tab request before loading any customer data.
        abort_unless(array_key_exists($tab, $tabs), 403);

        $customer->load('customerProfile:id,user_id,occupation,city,region,kyc_status');
        $data = [
            'tabs' => $tabs, 'tab' => $tab, 'filters' => $filters,
            'liability' => null, 'savingsSummary' => null, 'paymentSummary' => null,
            'payoutSummary' => null, 'supportSummary' => null,
            'challenges' => null, 'payments' => null, 'payouts' => null, 'tickets' => null,
            'accountHistory' => null, 'auditActivity' => null, 'lastContribution' => null,
            'verifiedByChallenge' => null,
        ];

        if ($tab === 'overview' && $actor->can('finance.customer-balances.view')) {
            $data['liability'] = $this->liabilities->balance($customer->id);
        }

        if (in_array($tab, ['overview', 'savings'], true) && isset($tabs['savings'])) {
            $query = SavingsChallenge::query()->where('user_id', $customer->id);
            $counts = (clone $query)->selectRaw('status, COUNT(*) AS total')
                ->groupBy('status')->pluck('total', 'status');

            $data['savingsSummary'] = [
                'total' => (int) $counts->sum(),
                'active' => (int) $counts->get('active', 0),
                'pending' => (int) $counts->get('pending', 0),
                'pending_payment' => (int) $counts->get('pending_payment', 0),
                'completed' => (int) $counts->get('completed', 0),
                'suspended' => (int) $counts->get('suspended', 0),
            ];

            if ($tab === 'savings') {
                $data['challenges'] = (clone $query)
                    ->when($filters['challenge_status'] ?? null, fn ($q, $status) => $q->where('status', $status))
                    ->with('product:id,name')
                    ->withExists(['acceptance as has_accepted_agreement' => fn ($q) => $q->where('user_id', $customer->id)])
                    ->withCount(['schedules as overdue_installments_count' => fn ($q) => $q->overdue(today('Africa/Accra')->toDateString())])
                    ->latest('id')->paginate(15)->withQueryString();

                // Allocation-derived figures require both savings and payment permissions.
                if (isset($tabs['payments'])) {
                    $data['verifiedByChallenge'] = $this->dashboard->verifiedByChallenge(
                        $customer, $data['challenges']->getCollection()->modelKeys()
                    );
                }
            }
        }

        if (in_array($tab, ['overview', 'payments'], true) && isset($tabs['payments'])) {
            $query = Payment::query()->where('user_id', $customer->id)->where('currency', 'GHS')
                ->whereHas('challenge', fn ($q) => $q->where('user_id', $customer->id));

            $counts = (clone $query)->selectRaw('status, COUNT(*) AS total')
                ->groupBy('status')->pluck('total', 'status');
            $data['paymentSummary'] = [
                'approved' => (int) $counts->get('approved', 0),
                'pending' => (int) $counts->get('pending', 0),
                'rejected' => (int) $counts->get('rejected', 0),
                'pending_amount' => bcadd((string) (clone $query)->where('status', 'pending')->sum('amount'), '0', 2),
            ];
            $data['lastContribution'] = (clone $query)->where('status', 'approved')->max('verified_at');
            if ($tab === 'payments') {
                $data['payments'] = (clone $query)
                    ->when($filters['payment_status'] ?? null, fn ($q, $status) => $q->where('status', $status))
                    ->with('challenge:id,name')
                    ->latest('submitted_at')->latest('id')->paginate(20)->withQueryString();
            }
        }

        if (in_array($tab, ['overview', 'payouts'], true) && isset($tabs['payouts'])) {
            $query = SavingsPayoutRequest::query()
                ->where('user_id', $customer->id)->where('currency', 'GHS')
                ->whereHas('challenge', fn ($q) => $q->where('user_id', $customer->id));
            $counts = (clone $query)->selectRaw('status, COUNT(*) AS total')
                ->groupBy('status')->pluck('total', 'status');
            $data['payoutSummary'] = [
                'total' => (int) $counts->sum(),
                'in_review' => (int) $counts->only(['requested', 'under_review', 'reviewed', 'authorized'])->sum(),
                'reserved_or_processing' => (int) $counts->only(['approved', 'processing'])->sum(),
                'exception' => (int) $counts->get('exception', 0),
                'settled' => (int) $counts->get('settled', 0),
            ];

            if ($tab === 'payouts') {
                $data['payouts'] = (clone $query)
                    ->when($filters['payout_status'] ?? null, fn ($q, $status) => $q->where('status', $status))
                    ->select('id', 'user_id', 'savings_challenge_id', 'reference', 'status', 'currency', 'net_amount', 'requested_at', 'assigned_to')
                    ->with(['challenge:id,name,challenge_code', 'activeDisbursement:id,savings_payout_request_id,status', 'assignedOfficer:id,name'])
                    ->latest('requested_at')->latest('id')->paginate(15)->withQueryString();
            }
        }

        if (in_array($tab, ['overview', 'support'], true) && isset($tabs['support'])) {
            $query = SupportTicket::query()->where('user_id', $customer->id);
            $counts = (clone $query)->selectRaw('status, COUNT(*) AS total')
                ->groupBy('status')->pluck('total', 'status');
            $data['supportSummary'] = [
                'total' => (int) $counts->sum(),
                'open' => (int) $counts->only(['open', 'in_progress', 'awaiting_customer'])->sum(),
            ];
            if ($tab === 'support') {
                $data['tickets'] = (clone $query)
                    ->when($filters['ticket_status'] ?? null, fn ($q, $status) => $q->where('status', $status))
                    ->select('id', 'user_id', 'assigned_to', 'ticket_number', 'subject', 'category', 'priority', 'status', 'last_message_at')
                    ->with('assignedOfficer:id,name')
                    ->latest('last_message_at')->latest('id')->paginate(15)->withQueryString();
            }
        }

        if ($tab === 'history') {
            $data['accountHistory'] = $customer->accountReviews()
                ->with('reviewer:id,name')->latest('id')->paginate(20)->withQueryString();
        }

        if ($tab === 'audit') {
            // Do not load raw snapshots, IPs, user agents or attachment/account evidence.
            $data['auditActivity'] = AdminAuditLog::query()->where('subject_user_id', $customer->id)
                ->select('id', 'actor_id', 'subject_user_id', 'action', 'entity_type', 'entity_id', 'created_at')
                ->with('actor:id,name')->latest('id')->paginate(20)->withQueryString();
        }

        return $data;
    }
}
