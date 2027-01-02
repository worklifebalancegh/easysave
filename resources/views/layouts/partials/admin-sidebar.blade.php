@php
    // Presentation only. Route middleware and existing StaffAccess remain authoritative.
    $navItem = fn ($label, $route, $permission = null, $patterns = null, $params = []) => [
        'label' => $label, 'route' => $route, 'permission' => $permission,
        'patterns' => (array) ($patterns ?? (str_ends_with($route, '.index') ? substr($route, 0, -5).'*' : $route)),
        'params' => $params,
    ];
    $groups = [];
    if ($staffWorkspace) {
        $overview = $navItem('My workspace', 'staff.home');
        foreach (\App\Support\StaffAccess::links($adminUser) as $link) {
            $group = match (true) {
                str_starts_with($link['route'], 'admin.customers.'), str_starts_with($link['route'], 'admin.onboarding.') => 'Customers',
                str_starts_with($link['route'], 'admin.savings-payouts.') => 'Payouts',
                str_starts_with($link['route'], 'admin.savings-'), str_starts_with($link['route'], 'admin.payments.') => 'Savings & payments',
                str_starts_with($link['route'], 'admin.finance.') => 'Finance',
                str_starts_with($link['route'], 'admin.support.') => 'Customer support',
                default => 'Operations',
            };
            $patterns = $link['route'] === 'admin.finance.external.index' ? 'admin.finance.external.*' : null;
            $groups[$group][] = $navItem($link['label'], $link['route'], null, $patterns);
        }
    } else {
        $overview = $navItem('Dashboard', 'admin.dashboard', 'admin.dashboard.view');
        $groups = [
            'Customers' => [
                $navItem('Onboarding center', 'admin.onboarding.index', 'customers.onboard'),
                $navItem('All customers', 'admin.customers.index', 'customers.view'),
                $navItem('Pending approvals', 'admin.customers.index', 'customers.view', 'admin.customers.index', ['status' => 'pending']),
                $navItem('KYC reviews', 'admin.customers.index', 'customers.view', 'admin.customers.index', ['kyc' => 'pending']),
                $navItem('Profile corrections', 'admin.profile-corrections.index', 'profile-corrections.view'),
            ],
            'Savings & payments' => [
                $navItem('Savings products', 'admin.savings-products.index', 'savings-products.manage', ['admin.savings-products.*', 'admin.savings-agreements.*']),
                $navItem('Savings challenges', 'admin.savings-challenges.index', 'savings-challenges.view', ['admin.savings-challenges.*', 'admin.savings-maturity.*']),
                $navItem('SMS reminders', 'admin.savings-reminders.index', 'savings-reminders.send'),
                $navItem('Savings operations', 'admin.savings-operations.index', 'savings-challenges.view'),
                $navItem('Customer payments', 'admin.payments.index', 'payments.view'),
                $navItem('Record customer payment', 'admin.payments.record.index', 'payments.record'),
                $navItem('Receiving accounts', 'admin.payment-destinations.index', 'payment-destinations.view'),
                $navItem('Wallet statements', 'admin.wallet-statements.index', 'wallet-statements.view'),
                $navItem('Wallet transactions', 'admin.wallet-transactions.index', 'wallet-transactions.view'),
                $navItem('Payment reconciliation', 'admin.payment-reconciliation.index', 'payments.reconcile'),
            ],
            'Payouts' => [
                $navItem('Savings payouts', 'admin.savings-payouts.index', 'savings-payouts.view'),
                $navItem('Customer payout accounts', 'admin.payout-accounts.index', 'customer-payout-accounts.view'),
            ],
            'Financial operations' => [
                $navItem('Finance dashboard', 'admin.finance.index', 'finance.dashboard.view'),
                $navItem('General ledger', 'admin.finance.ledger', 'finance.ledger.view'),
                $navItem('Customer balances', 'admin.finance.customers', 'finance.customer-balances.view'),
                $navItem('Financial reconciliation', 'admin.finance.reconciliation.index', 'finance.reconciliation.view'),
                $navItem('Financial exceptions', 'admin.finance.exceptions.index', 'finance.reconciliation.view'),
            ],
            'External finance' => [
                $navItem('Overview', 'admin.finance.external.index', 'finance.external-reconciliation.view', ['admin.finance.external.index', 'admin.finance.external.reconciliation.*']),
                $navItem('Financial accounts', 'admin.finance.external.accounts.index', 'finance.external-accounts.view'),
                $navItem('Statements', 'admin.finance.external.statements.index', 'finance.statements.view'),
                $navItem('Transaction matching', 'admin.finance.external.matches.index', 'finance.external-matches.view'),
                $navItem('Matching approval queue', 'admin.finance.external.matches.index', 'finance.external-matches.verify', 'admin.finance.external.matches.index', ['status' => 'pending']),
                $navItem('Financial audit trail', 'admin.finance.external.audit.index', 'finance.audit.view'),
            ],
            'Customer support' => [
                $navItem('Support management', 'admin.support.index', 'support.tickets.view'),
            ],
            'Administration' => [
                ...(\App\Support\StaffAccess::isOwner($adminUser) ? [$navItem('Staff & permissions', 'admin.staff.index')] : []),
                $navItem('Audit logs', 'admin.audit-logs.index', 'audit-logs.view'),
            ],
        ];
    }
    $visible = fn ($item) => \Illuminate\Support\Facades\Route::has($item['route'])
        && (!$item['permission'] || $adminUser->can($item['permission']));
    $active = function ($item) use ($staffWorkspace) {
        if (!request()->routeIs(...$item['patterns'])) return false;
        if ($item['route'] === 'admin.payments.index' && request()->routeIs('admin.payments.record.*')) return false;
        foreach ($item['params'] as $key => $value) {
            if (request()->query($key) !== $value) return false;
        }
        if (!$staffWorkspace && request()->routeIs('admin.customers.index')) {
            if ($item['route'] === 'admin.customers.index') {
                $kycPending = request()->query('kyc') === 'pending';
                $approvalPending = request()->query('status') === 'pending';
                if ($item['params'] === []) return !$kycPending && !$approvalPending;
                if (isset($item['params']['status'])) return !$kycPending && $approvalPending;
            }
        }
        if (!$staffWorkspace && $item['route'] === 'admin.finance.external.matches.index'
            && request()->routeIs('admin.finance.external.matches.index') && $item['params'] === []
            && request()->query('status') === 'pending'
            && auth()->user()->can('finance.external-matches.verify')) return false;
        return true;
    };
    $linkClass = 'flex items-center gap-2.5 rounded-lg px-3 py-2.5 text-[13px] leading-5 transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-emerald-400';
    $activeClass = 'bg-emerald-500/15 font-semibold text-emerald-200';
    $inactiveClass = 'text-slate-300 hover:bg-white/5 hover:text-white';
@endphp
<nav aria-label="Administration navigation" class="admin-nav-scroll flex-1 space-y-2 overflow-y-auto px-3 py-4">
    @if($visible($overview))
        <a href="{{ route($overview['route']) }}" @if($active($overview)) aria-current="page" @endif
           class="{{ $linkClass }} {{ $active($overview) ? $activeClass : $inactiveClass }} mb-3 font-semibold">
            <span aria-hidden="true" class="h-2 w-2 shrink-0 rounded-sm {{ $active($overview) ? 'bg-emerald-400' : 'bg-slate-500' }}"></span>
            {{ $overview['label'] }}
        </a>
    @endif
    @foreach($groups as $groupLabel => $items)
        @php
            $items = array_values(array_filter($items, $visible));
            $groupActive = collect($items)->contains($active);
        @endphp
        @if(count($items))
            <details class="admin-nav-section border-t border-white/10 pt-2" @if($groupActive) open @endif>
                <summary class="flex cursor-pointer items-center justify-between gap-2 rounded-lg px-3 py-2.5 text-sm font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-emerald-400 {{ $groupActive ? 'text-emerald-200' : 'text-slate-300 hover:bg-white/5 hover:text-white' }}">
                    <span>{{ $groupLabel }}</span>
                    <span aria-hidden="true" class="admin-nav-chevron text-lg leading-none text-slate-400 transition-transform">›</span>
                </summary>
                <div class="ml-3 space-y-0.5 border-l border-white/10 pl-2 pt-1">
                    @foreach($items as $item)
                        <a href="{{ route($item['route'], $item['params']) }}" @if($active($item)) aria-current="page" @endif
                           class="{{ $linkClass }} {{ $active($item) ? $activeClass : $inactiveClass }}">
                            {{ $item['label'] }}
                        </a>
                    @endforeach
                </div>
            </details>
        @endif
    @endforeach
</nav>
