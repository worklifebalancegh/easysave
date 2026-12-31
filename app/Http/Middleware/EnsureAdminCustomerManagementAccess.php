<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminCustomerManagementAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $actor = $request->user();
        abort_unless(
            $actor && $actor->hasRole('admin') && $actor->is_active
                && $actor->hasVerifiedEmail() && !$actor->must_change_password,
            403,
            'Customer management requires an active, verified administrator with no outstanding password change.'
        );
        return $next($request);
    }
}
