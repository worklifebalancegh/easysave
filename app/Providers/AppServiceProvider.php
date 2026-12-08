<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Laravel\Fortify\Fortify;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Event;
use Illuminate\Auth\Events\Login;
use App\Listeners\UpdateLastLoginDetails;
use Illuminate\Support\Facades\View;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
        // Protect against brute-forcing the 6-digit code
        RateLimiter::for('verification-attempts', function (Request $request) {
            return Limit::perMinute(5)->by($request->user()->id)
                ->response(fn() => back()->withErrors(['code' => 'Too many attempts. Try again later.']));
        });

        // Protect against email spamming
        RateLimiter::for('resend-verification', function (Request $request) {
            return Limit::perMinute(1)->by($request->user()->id)
                ->response(fn() => back()->with('error', 'Please wait before requesting a new code.'));
        });

        //
        Fortify::twoFactorChallengeView(function () {
           return view('auth.two-factor-challenge');
        });

        // Implicitly grant "Super Admin" role all permissions
        Gate::before(function ($user, $string) {
            return $user->hasRole('admin') ? true : null;
        });

        //Last Logged in user event
        Event::listen(
            Login::class,
            UpdateLastLoginDetails::class
        );

    }
}
