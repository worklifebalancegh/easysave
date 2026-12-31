<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;


class EnsureCustomerProfileIsComplete
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {

        $user = $request->user();

         // Allow unauthenticated requests to be handled by auth middleware.
         if (!$user) {
             return $next($request);
         }

         // Allow access to onboarding routes even when the profile is incomplete.
         if ($request->routeIs('onboarding.*')) {
             return $next($request);
         }

         if ($user->hasRole('admin') || \App\Support\StaffAccess::isStaff($user)) {
              return $next($request);
          }

         // Check whether the authenticated customer has a profile.
         $profileExists = $user->customerProfile()->exists();

         if (!$profileExists) {
             return redirect()
                 ->route('onboarding.profile')
                 ->with(
                     'status',
                     'Please complete your customer profile before accessing your dashboard.'
                 );
         }

         return $next($request);

    }

}
