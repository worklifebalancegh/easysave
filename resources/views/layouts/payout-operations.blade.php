
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>

    <meta charset="utf-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <meta name="referrer" content="no-referrer">

    <title>
        @yield('title', 'Payout Operations') — EasySaveGH
    </title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])

</head>

<body class="min-h-screen bg-slate-50 text-slate-900">

    <header class="border-b bg-white">

        <div class="mx-auto flex max-w-7xl
                    items-center justify-between
                    gap-4 px-5 py-4">

            <div>

                <p class="font-bold text-emerald-800">
                    EasySaveGH
                </p>

                <p class="text-xs text-slate-500">
                    Payout Operations
                </p>

            </div>

            <div class="flex items-center gap-4">
                @if(\App\Support\StaffAccess::isStaff(auth()->user()))
                    <a href="{{ route('staff.home') }}" class="text-sm font-medium">Staff Workspace</a>
                @endif

                <a href="{{ route(
                    'admin.savings-payouts.index'
                ) }}"
                   class="text-sm font-medium">

                    Payout Queue

                </a>

                <form method="POST"
                      action="{{ route('logout') }}">

                    @csrf

                    <button class="text-sm text-slate-600">
                        Sign Out
                    </button>

                </form>

            </div>

        </div>

    </header>

    <main class="mx-auto max-w-7xl px-5 py-8">

        @yield('dashboard-content')

    </main>

</body>

</html>
