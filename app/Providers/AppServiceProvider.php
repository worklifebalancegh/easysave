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


use App\Models\User;
use App\Services\Security\AccountSecurityService;
use Illuminate\Auth\Events\PasswordReset;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use App\Services\Development\DevelopmentClock;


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
        if (
              config('development.payout_testing_enabled')
              || config('development.simulated_date')
          ) {

              $clock = app(DevelopmentClock::class);

              $clock->assertSafeEnvironment();

              $clock->apply();
          }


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
            if ($user->hasRole('admin')) {
                return \App\Support\StaffAccess::isOwner($user);
            }
            if (\App\Support\StaffAccess::isManaged($user) && !\App\Support\StaffAccess::isOperator($user)) {
                return false;
            }
            return null;
        });

        //Last Logged in user event
        Event::listen(
            Login::class,
            UpdateLastLoginDetails::class
        );

        //Account Security
        $securityEvents = [
            Login::class =>
                'login_successful',

            PasswordReset::class =>
                'password_reset',

            TwoFactorAuthenticationEnabled::class =>
                'two_factor_setup_started',

            TwoFactorAuthenticationConfirmed::class =>
                'two_factor_confirmed',

            TwoFactorAuthenticationDisabled::class =>
                'two_factor_disabled',

            RecoveryCodesGenerated::class =>
                'recovery_codes_regenerated',
        ];

        foreach ($securityEvents as $eventClass => $eventName) {

            if (!class_exists($eventClass)) {
                continue;
            }

            Event::listen(
                $eventClass,
                function ($event) use ($eventName) {

                    $user = $event->user ?? null;

                    if (!$user instanceof User) {
                        return;
                    }

                    app(AccountSecurityService::class)
                        ->recordSafely(
                            $user,
                            $eventName,
                            app()->runningInConsole()
                                ? null
                                : request()
                        );
                }
            );
        }


    }
}
