<?php

namespace App\Http\Middleware;

use App\Support\StaffAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EnsureStaffSession
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if ($user && StaffAccess::isManaged($user)) {
            $valid = StaffAccess::isOperator($user) && $user->is_active
                && hash_equals((string) $user->staff_access_version, (string) $request->session()->get('staff_access_version', ''));
            if (!$valid) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                return redirect()->route('login')->with('error', 'Staff access has changed. Please sign in again.');
            }
        }
        return $next($request);
    }
}
