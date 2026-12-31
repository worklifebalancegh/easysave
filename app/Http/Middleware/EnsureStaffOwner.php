<?php

namespace App\Http\Middleware;

use App\Support\StaffAccess;
use Closure;
use Illuminate\Http\Request;

class EnsureStaffOwner
{
    public function handle(Request $request, Closure $next)
    {
        $actor = $request->user();
        abort_unless($actor && StaffAccess::isOwner($actor) && $actor->is_active
            && $actor->hasVerifiedEmail() && !$actor->must_change_password, 403);
        return $next($request);
    }
}
