
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', 'Administration') | EasySaveGH</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        [x-cloak] { display: none !important; }
    </style>
</head>

<body class="bg-slate-50 text-slate-900 antialiased">

<div x-data="{ sidebarOpen: false, userMenuOpen: false }" class="min-h-screen">

    {{-- Mobile overlay --}}
    <div
        x-cloak
        x-show="sidebarOpen"
        @click="sidebarOpen = false"
        class="fixed inset-0 z-40 bg-slate-950/60 lg:hidden"
    ></div>

    {{-- Sidebar --}}
    <aside
        :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
        class="fixed inset-y-0 left-0 z-50 flex w-72 flex-col bg-slate-950 text-slate-300 transition-transform duration-200 lg:translate-x-0"
    >

        <div class="flex h-20 items-center justify-between border-b border-white/10 px-6">
            <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-3">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-emerald-500 text-xl font-bold text-white">
                    E
                </div>

                <div>
                    <div class="text-lg font-bold text-white">
                        EasySaveGH
                    </div>
                    <div class="text-xs text-emerald-400">
                        Administration
                    </div>
                </div>
            </a>

            <button
                @click="sidebarOpen = false"
                class="lg:hidden"
                aria-label="Close menu"
            >
                ✕
            </button>
        </div>

        <nav class="flex-1 space-y-1 overflow-y-auto px-4 py-6">

            <p class="mb-3 px-3 text-xs font-semibold uppercase tracking-widest text-slate-500">
                Overview
            </p>

            <a
                href="{{ route('admin.dashboard') }}"
                class="flex items-center gap-3 rounded-xl px-4 py-3 text-sm font-medium
                {{ request()->routeIs('admin.dashboard')
                    ? 'bg-emerald-600 text-white'
                    : 'hover:bg-white/10 hover:text-white' }}"
            >
                <span>▦</span>
                Dashboard
            </a>

            <p class="mb-3 mt-8 px-3 text-xs font-semibold uppercase tracking-widest text-slate-500">
                Customer Management
            </p>





            <a
                href="{{ route('admin.customers.index') }}"
                class="flex items-center gap-3 rounded-xl px-4 py-3 text-sm font-medium
                {{ request()->routeIs('admin.customers.*')
                    ? 'bg-emerald-600 text-white'
                    : 'hover:bg-white/10 hover:text-white' }}"
            >
                <span>♙</span>
                All Customers
            </a>

            <a
                href="{{ route('admin.customers.index', ['status' => 'pending']) }}"
                class="flex items-center gap-3 rounded-xl px-4 py-3 text-sm font-medium hover:bg-white/10 hover:text-white"
            >
                <span>◷</span>
                Pending Approvals
            </a>

            <a
                href="{{ route('admin.customers.index', ['kyc' => 'pending']) }}"
                class="flex items-center gap-3 rounded-xl px-4 py-3 text-sm font-medium hover:bg-white/10 hover:text-white"
            >
                <span>✓</span>
                KYC Reviews
            </a>

            @can('profile-corrections.view')

                <a href="{{ route('admin.profile-corrections.index') }}"
                   class="flex items-center gap-3 rounded-xl
                          px-3 py-3 text-sm font-medium
                          {{ request()->routeIs(
                              'admin.profile-corrections.*'
                          )
                              ? 'bg-emerald-50 text-emerald-700'
                              : 'text-slate-600 hover:bg-slate-50' }}">

                    Profile Corrections

                </a>

            @endcan



            @can('customer-payout-accounts.view')

                <a href="{{ route('admin.payout-accounts.index') }}"
                   class="flex items-center gap-3 rounded-xl px-4 py-3
                          text-sm font-medium
                          {{ request()->routeIs('admin.payout-accounts.*')
                              ? 'bg-emerald-50 text-emerald-700'
                              : 'text-slate-600 hover:bg-slate-50' }}">

                    <span>Customer Payout Accounts</span>

                </a>

            @endcan


            @can('savings-payouts.view')

                <a href="{{ route('admin.savings-payouts.index') }}"
                   class="flex items-center gap-3 rounded-xl px-4 py-3
                          text-sm font-medium">

                    Savings Payouts

                </a>

            @endcan






            <div class="space-y-1 px-4 text-sm text-slate-500">
                <div class="py-2">

                  <a
                      href="{{ route('admin.savings-products.index') }}"
                      class="block rounded-xl px-4 py-3 text-sm font-medium text-slate-300 hover:bg-white/10 hover:text-white"
                  >
                      Savings Products
                  </a>

                </div>

                @can('savings-challenges.view')
                <div class="py-2">
                  <a
                      href="{{ route('admin.savings-challenges.index') }}"
                      class="block rounded-xl px-4 py-3 text-sm font-medium text-slate-300 hover:bg-white/10 hover:text-white"
                  >
                      Savings Challenges
                  </a>
                </div>
                @endcan

                <div class="py-2">

                  @can('savings-challenges.view')

                      <a href="{{ route('admin.savings-operations.index') }}"
                         class="flex items-center gap-3 rounded-xl px-4 py-3
                             {{ request()->routeIs('admin.savings-operations.*')
                                  ? 'bg-emerald-700 text-white'
                                  : 'hover:bg-slate-100' }}">

                          <span>Savings Operations</span>

                      </a>

                  @endcan

                </div>



                <div class="py-2">Contributions · Planned</div>

                <div class="py-2">

                  <a
                      href="{{ route('admin.payments.index') }}"
                      class="block rounded-xl px-4 py-3 text-sm font-medium text-slate-300 hover:bg-white/10 hover:text-white"
                  >
                      Payments
                  </a>


                  @can('payment-destinations.view')
                  <a href="{{ route('admin.payment-destinations.index') }}"
                     class="block rounded-xl px-4 py-3 text-sm font-medium hover:bg-slate-800">
                      Payment Settings
                  </a>
                  @endcan

                  @can('wallet-statements.view')
                  <a href="{{ route('admin.wallet-statements.index') }}"
                     class="block rounded-xl px-4 py-3 text-sm font-medium hover:bg-slate-800">
                      Wallet Statements
                  </a>
                  @endcan

                  @can('wallet-transactions.view')
                  <a href="{{ route('admin.wallet-transactions.index') }}"
                     class="block rounded-xl px-4 py-3 text-sm font-medium hover:bg-slate-800">
                      Wallet Transactions
                  </a>
                  @endcan

                  @can('payments.reconcile')
                  <a href="{{ route('admin.payment-reconciliation.index') }}"
                     class="block rounded-xl px-4 py-3 text-sm font-medium hover:bg-slate-800">
                      Reconciliation
                  </a>
                  @endcan

                  @can('payments.view')
                  <a href="{{ route('admin.payments.index') }}"
                     class="block rounded-xl px-4 py-3 text-sm font-medium hover:bg-slate-800">
                      Customer Payments
                  </a>
                  @endcan


                </div>


            </div>

            <p class="mb-3 mt-8 px-3 text-xs font-semibold uppercase tracking-widest text-slate-500">
                Financial Operations
            </p>



          @canany([
              'finance.external-reconciliation.view',
              'finance.external-accounts.view',
              'finance.statements.view',
              'finance.external-matches.view',
          ])

              <div x-data="{
                  open: {{ request()->routeIs('admin.finance.external.*')
                      ? 'true'
                      : 'false' }}
              }">

                  <button type="button"
                          @click="open = !open"
                          class="flex w-full items-center justify-between rounded-lg px-4 py-3 text-sm font-medium">

                      <span>External Finance</span>

                      <span x-text="open ? '−' : '+'"></span>
                  </button>

                  <div x-show="open"
                       x-cloak
                       class="ml-4 space-y-1 border-l pl-3">

                      @can('finance.external-reconciliation.view')
                          <a href="{{ route('admin.finance.external.index') }}"
                             class="block rounded-lg px-4 py-2 text-sm">
                              Overview
                          </a>
                      @endcan

                      @can('finance.external-accounts.view')
                          <a href="{{ route('admin.finance.external.accounts.index') }}"
                             class="block rounded-lg px-4 py-2 text-sm">
                              Financial Accounts
                          </a>
                      @endcan

                      @can('finance.statements.view')
                          <a href="{{ route('admin.finance.external.statements.index') }}"
                             class="block rounded-lg px-4 py-2 text-sm">
                              Statements
                          </a>
                      @endcan

                      @can('finance.external-matches.view')
                          <a href="{{ route('admin.finance.external.matches.index') }}"
                             class="block rounded-lg px-4 py-2 text-sm">
                              Transaction Matching
                          </a>
                      @endcan

                      @can('finance.external-matches.verify')
                          <a href="{{ route(
                              'admin.finance.external.matches.index',
                              ['status' => 'pending']
                          ) }}"
                             class="block rounded-lg px-4 py-2 text-sm">
                              Matching Approval Queue
                          </a>
                      @endcan

                  </div>
              </div>

          @endcanany


            <p class="mb-3 mt-8 px-3 text-xs font-semibold uppercase tracking-widest text-slate-500">
                System
            </p>

            <div class="space-y-1 px-4 text-sm text-slate-500">
                <div class="py-2">Reports · Planned</div>

                <div class="py-2">Staff & Permissions · Planned</div>

                <div class="py-2">

                  @can('support.tickets.view')

                      <a href="{{ route('admin.support.index') }}">

                          Support Management

                      </a>

                  @endcan

                </div>



                <div class="py-2">
                  @can('finance.audit.view')

                    <a href="{{ route('admin.finance.external.audit.index') }}"
                       class="block rounded-lg px-4 py-2 text-sm">

                        Financial Audit Trail

                    </a>

                @endcan

                  <a
                      href="{{ route('admin.audit-logs.index') }}"
                      class="block rounded-xl px-4 py-3 text-sm font-medium text-slate-300 hover:bg-white/10 hover:text-white"
                  >
                      Audit Logs
                  </a>
                </div>
                <div class="py-2">Settings · Planned</div>
            </div>

        </nav>

        <div class="border-t border-white/10 p-5">
            <p class="truncate text-sm font-semibold text-white">
                {{ auth()->user()->name }}
            </p>
            <p class="mt-1 text-xs text-slate-400">
                Administrator
            </p>
        </div>
    </aside>

    {{-- Main area --}}
    <div class="min-h-screen lg:pl-72">

        <header class="sticky top-0 z-30 flex h-20 items-center justify-between border-b border-slate-200 bg-white px-4 sm:px-8">

            <div class="flex items-center gap-4">
                <button
                    @click="sidebarOpen = true"
                    class="rounded-lg p-2 hover:bg-slate-100 lg:hidden"
                    aria-label="Open menu"
                >
                    ☰
                </button>

                <div>
                    <h1 class="text-lg font-bold">
                        @yield('page_heading', 'Administration')
                    </h1>
                    <p class="text-xs text-slate-500">
                        EasySaveGH Management Portal
                    </p>
                </div>
            </div>

            <div class="relative" @click.outside="userMenuOpen = false">
                <button
                    @click="userMenuOpen = !userMenuOpen"
                    class="flex items-center gap-3 rounded-xl p-2 hover:bg-slate-50"
                >
                    <div class="flex h-10 w-10 items-center justify-center rounded-full bg-emerald-100 font-bold text-emerald-700">
                        {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                    </div>

                    <span class="hidden text-sm font-semibold sm:block">
                        {{ auth()->user()->name }}
                    </span>
                    <span>⌄</span>
                </button>

                <div
                    x-cloak
                    x-show="userMenuOpen"
                    class="absolute right-0 mt-2 w-48 rounded-xl border border-slate-200 bg-white p-2 shadow-lg"
                >
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button
                            type="submit"
                            class="w-full rounded-lg px-3 py-2 text-left text-sm text-red-600 hover:bg-red-50"
                        >
                            Sign Out
                        </button>
                    </form>
                </div>
            </div>

        </header>

        <main class="mx-auto max-w-7xl space-y-6 p-4 sm:p-8">

            @foreach(['success', 'error', 'status'] as $type)
                @if(session($type))
                    <div class="rounded-xl border border-slate-200 bg-white p-4 text-sm">
                        {{ session($type) }}
                    </div>
                @endif
            @endforeach

            @yield('content')

        </main>
    </div>

</div>

</body>
</html>
