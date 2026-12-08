<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In | {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-gradient-to-br from-amber-50/40 via-white to-emerald-50/40 text-slate-900 min-h-screen flex items-center justify-center p-4">

    <div class="bg-white w-full max-w-md rounded-3xl p-8 sm:p-10 shadow-xl border border-slate-200/80">

        <!-- Logo & Brand Header -->
        <!-- Logo & Brand Header -->
                <div class="text-center mb-8">
                    <a href="{{ route('home') }}" class="inline-flex flex-col items-center gap-3 group">
                        <img src="{{ asset('logo/logo.png') }}" alt="EASY SAVE" class="h-16 w-auto object-contain transition-transform group-hover:scale-105" />
                        <div>
                            <span class="font-serif-luxury text-xl font-bold tracking-widest text-slate-900 group-hover:text-amber-700 transition">ESAY</span>
                            <span class="block text-[9px] tracking-[0.3em] font-bold text-amber-600 uppercase mt-0.5">SAVE</span>
                        </div>
                    </a>
                    <h2 class="text-xl font-bold text-slate-900 font-serif-luxury mt-6">Welcome Back</h2>
                    <p class="text-xs text-slate-500 mt-1">Please sign in to access your account & orders.</p>
                </div>

        <!-- Validation Errors -->
        @if ($errors->any())
            <div class="mb-6 p-4 bg-rose-50 border border-rose-200 text-rose-800 rounded-2xl text-xs space-y-1">
                @foreach ($errors->all() as $error)
                    <p class="font-semibold">{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('login') }}" class="space-y-5">
            @csrf

            <!-- Email Address -->
            <div>
                <label class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-2">Email or Phone Number</label>
                <input type="text" name="email" value="{{ old('email') }}" required autofocus
                    class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-2xl text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-amber-600 focus:bg-white transition">
                @error('email')
                    <p class="text-rose-600 text-xs mt-1.5 font-semibold">{{ $message }}</p>
                @enderror
            </div>

            <!-- Password -->
            <div>
                <label class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-2">Password</label>
                <input type="password" name="password" required
                    class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-2xl text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-amber-600 focus:bg-white transition">
            </div>

            <!-- Remember Me & Forgot Password -->
            <div class="flex items-center justify-between text-xs pt-1">
                <label class="inline-flex items-center cursor-pointer">
                    <input type="checkbox" name="remember" class="rounded border-slate-300 text-amber-600 focus:ring-amber-500 w-4 h-4">
                    <span class="ml-2 text-slate-600 font-medium">Remember me</span>
                </label>
                @if (Route::has('password.request'))
                    <a href="{{ route('password.request') }}" class="text-amber-700 hover:text-amber-800 font-bold transition">Forgot password?</a>
                @endif
            </div>

            <!-- Submit Button (Amber Accent) -->
            <button type="submit"
                class="w-full bg-amber-600 hover:bg-amber-500 text-white font-bold py-3.5 px-4 rounded-2xl text-xs uppercase tracking-widest transition duration-300 shadow-lg shadow-amber-600/20">
                Sign In
            </button>
        </form>

        <!-- Register Link -->
        <p class="mt-8 text-center text-xs text-slate-500">
            Don't have an account?
            <a href="{{ route('register') }}" class="text-emerald-700 hover:text-emerald-800 font-bold uppercase tracking-wider ml-1 transition">Create Account</a>
        </p>

    </div>
</body>
</html>
