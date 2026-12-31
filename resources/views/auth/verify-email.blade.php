<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Account Verification | {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-50 min-h-screen flex items-center justify-center p-6">

    <div class="w-full max-w-md" x-data="{ cooldown: 0 }">

        {{-- Verification Card --}}
        <div class="bg-white p-10 rounded-[3rem] shadow-2xl shadow-slate-200/60 border border-slate-100 text-center">

            <div class="w-20 h-20 bg-blue-600 rounded-[2rem] flex items-center justify-center mx-auto mb-8 text-white shadow-lg shadow-blue-200">
                <svg class="w-10 h-10" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-width="2.5" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path></svg>
            </div>

            <h2 class="text-3xl font-900 text-slate-900 uppercase tracking-tighter mb-3">Verification Required</h2>
            <p class="text-[11px] font-900 text-slate-400 uppercase tracking-widest mb-8 leading-relaxed">
                @if(\App\Support\StaffAccess::isManaged(auth()->user())) Request a verification code using the button below. @else We sent a 6-digit code to your email. @endif <br> The code expires in 10 minutes.
            </p>

            <form method="POST" action="{{ route('verification.verify-code') }}" class="space-y-6">
                @csrf
                <input type="text" name="code" placeholder="000000" maxlength="6" required
                       class="w-full bg-slate-50 border-2 border-transparent text-center text-4xl font-900 tracking-[0.5em] py-6 rounded-[2rem] focus:border-blue-600 focus:bg-white transition uppercase placeholder:text-slate-200">

                @error('code')
                    <span class="block text-[10px] font-900 text-rose-600 uppercase tracking-widest">{{ $message }}</span>
                @enderror

                <button type="submit"
                        class="w-full bg-slate-900 hover:bg-black text-white py-5 rounded-[1.5rem] font-900 text-[10px] uppercase tracking-[0.2em] transition-all shadow-xl active:scale-[0.98]">
                    Verify Access
                </button>
            </form>

            <form method="POST" action="{{ route('verification.send') }}"
                  @submit="cooldown = 60; let i = setInterval(() => { cooldown--; if(cooldown <= 0) clearInterval(i) }, 1000)">
                @csrf
                <button type="submit"
                        class="mt-8 text-[10px] font-900 text-slate-400 uppercase tracking-[0.2em] underline decoration-2 underline-offset-4 hover:text-blue-600 disabled:opacity-50"
                        :disabled="cooldown > 0">
                    <span x-show="cooldown <= 0">Resend Code</span>
                    <span x-show="cooldown > 0">Resend available in <span x-text="cooldown"></span>s</span>
                </button>
            </form>
        </div>

        {{-- Footer --}}
        <div class="mt-8 text-center">
            <p class="text-[9px] font-900 text-slate-400 uppercase tracking-widest mb-3">
                Logged in as <span class="text-slate-600">{{ auth()->user()->email }}</span>
            </p>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="text-[10px] font-900 text-blue-600 uppercase tracking-[0.2em] hover:text-slate-900 transition">
                    Use Different Account
                </button>
            </form>
        </div>

    </div>
</body>
</html>
