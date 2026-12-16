
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Support Management') | EasySaveGH</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="min-h-screen bg-slate-50 text-slate-900">

    <header class="border-b bg-white">

        <div class="mx-auto flex max-w-7xl flex-wrap
                    items-center justify-between gap-4 p-5">

            <a href="{{ route('admin.support.index') }}"
               class="text-lg font-bold text-emerald-800">

                EasySaveGH Support

            </a>

            <div class="flex items-center gap-4 text-sm">

                <span>{{ auth()->user()->name }}</span>

                @if(auth()->user()->hasRole('admin'))
                    <a href="{{ route('dashboard') }}">
                        Admin Dashboard
                    </a>
                @endif

                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="text-red-700">Sign Out</button>
                </form>

            </div>

        </div>

    </header>

    <main class="mx-auto max-w-7xl p-5">

        @if(session('success'))
            <div class="mb-5 rounded-xl bg-emerald-50
                        p-4 text-sm text-emerald-800">
                {{ session('success') }}
            </div>
        @endif

        @if($errors->any())
            <div class="mb-5 rounded-xl bg-red-50
                        p-4 text-sm text-red-700">

                @foreach($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach

            </div>
        @endif

        @yield('content')

    </main>

</body>

</html>
