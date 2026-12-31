<?php

namespace App\Http\Responses;

use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;

class LoginResponse implements LoginResponseContract
{
    /**
     * Create an HTTP response that represents the given object.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Symfony\Component\HttpFoundation\Response
     */
    public function toResponse($request)
    {
        $user = $request->user();

        if ($response = \App\Support\StaffAccess::finishLogin($request)) {
            return $response;
        }

        // Admin redirect
        if ($user->hasRole('admin')) {
            return redirect()->intended('/admin/dashboard');
        }

        // Consumer redirect
        if ($user->hasRole('customer')) {
            // Check if customer has completed profile setup
            if (!$user->customerProfile) {
                return redirect()->intended('/onboarding/profile');
            }
            return redirect()->intended('dashboard');
        }

        // Consumer/Client redirect
        return redirect()->intended('/home');
    }
}
