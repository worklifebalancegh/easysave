<?php

namespace App\Http\Middleware;

use App\Support\StaffAccess;
use Closure;
use Illuminate\Http\Request;

class EnsureAdministrativeAreaAccess
{
    public function handle(Request $request, Closure $next)
    {
        $actor = $request->user();
        abort_unless($actor, 403);
        if (StaffAccess::isOwner($actor)) return $next($request);

        abort_unless(StaffAccess::isOperator($actor) && $actor->is_active
            && $actor->hasVerifiedEmail() && !$actor->must_change_password, 403);
        $permissions = config('staff.core_routes', [])[$request->route()?->getName()] ?? null;
        abort_unless(is_array($permissions), 403);
        foreach ($permissions as $permission) abort_unless($actor->can($permission), 403);
        return $next($request);
    }
}
