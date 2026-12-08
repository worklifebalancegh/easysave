<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ForcePasswordChange
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {

       if (auth()->check() && auth()->user()->must_change_password) {
             if (!$request->is('password/reset*') && !$request->routeIs('logout')) {
                 return redirect()->route('password.reset.form') // Create this route/view
                     ->with('warning', 'You must change your temporary password.');
             }
        }

        return $next($request);
    }
}
