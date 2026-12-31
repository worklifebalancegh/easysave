<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

use App\Http\Responses\LoginResponse;
use App\Http\Responses\RegisterResponse;
use App\Http\Responses\TwoFactorLoginResponse;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Fortify;

use Illuminate\Support\Facades\Auth;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\RegisterResponse as RegisterResponseContract;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
        // Custom Login Redirect Response
        $this->app->singleton(LoginResponseContract::class, LoginResponse::class);

        // Custom Registration Redirect Response
        $this->app->singleton(RegisterResponseContract::class, RegisterResponse::class);

        // Custom TwoFactorLoginResponse Redirect Response
        $this->app->singleton(TwoFactorLoginResponseContract::class, TwoFactorLoginResponse::class);

    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::redirectUserForTwoFactorAuthenticationUsing(RedirectIfTwoFactorAuthenticatable::class);

        Fortify::authenticateUsing(function (Request $request) {
            // 1. Retrieve the single input value
            $loginInput = $request->input('email');

            // 2. Query the user by checking BOTH columns
            $user = User::where('email', $loginInput)
                        ->orWhere('phone', $loginInput)
                        ->first();

            // 3. Verify user exists and password matches
            if ($user && $user->is_active && Hash::check($request->password, $user->password)) {
                return $user;
            }

            // 4. Return null if authentication fails
            return null;
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('passkeys', function (Request $request) {
            $credentialId = $request->input('credential.id');

            return Limit::perMinute(10)->by(
                ($credentialId ?: $request->session()->getId()).'|'.$request->ip()
            );
        });

        ///////////////////////////////////// AUTH ROUTES ////////////////////////////

        // Login View
        Fortify::loginView(function () {
            return view('auth.login');
        });

        // Registration View
        Fortify::registerView(function () {
            return view('auth.register');
        });

        // Request Password Reset Link View (The "Forgot Password" page)
        Fortify::requestPasswordResetLinkView(function () {
            return view('auth.forgot-password');
        });

        // Reset Password View (The actual form with the token)
        Fortify::resetPasswordView(function ($request) {
            return view('auth.reset-password', ['request' => $request]);
        });

        // Email Verification View
        Fortify::verifyEmailView(function () {
            return view('auth.verify-email');
        });

        // Confirm Password View (Used before sensitive actions)
        Fortify::confirmPasswordView(function () {
            return view('auth.confirm-password');
        });

        // Two-Factor Authentication Challenge View
        Fortify::twoFactorChallengeView(function () {
            return view('auth.two-factor-challenge');
        });

    }
}
