<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCustomerIsEligible
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
     public function handle(
              Request $request,
              Closure $next
          ): Response {
              $user = $request->user();

              abort_unless(
                  $user && $user->hasRole('customer'),
                  403
              );

              if ($user->account_status !== 'approved') {
                  return redirect()
                      ->route('dashboard')
                      ->with(
                          'error',
                          'Your account is not currently approved for this service.'
                      );
              }

              if (
                  $user->customerProfile?->kyc_status !== 'verified'
              ) {
                  return redirect()
                      ->route('customer.kyc.show')
                      ->with(
                          'error',
                          'Identity verification is required before using this service.'
                      );
              }

              return $next($request);
      }
}
