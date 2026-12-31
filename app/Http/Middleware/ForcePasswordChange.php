<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ForcePasswordChange
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->must_change_password && !$request->routeIs('logout')) {
            // Existing Fortify reset route is guest-only. Do not direct a logged-in
            // user to the nonexistent password.reset.form route.
            auth()->guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('password.request')
                ->with('status', 'Set a new password using your registered email address.');
        }

        return $next($request);
    }
}
