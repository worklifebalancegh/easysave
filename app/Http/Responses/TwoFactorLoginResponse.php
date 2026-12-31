<?php

namespace App\Http\Responses;

use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;

class TwoFactorLoginResponse implements TwoFactorLoginResponseContract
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

        // Merchant redirect
        if ($user->hasRole('customer')) {
            // Check if merchant has completed profile setup
            // if (!$user->serviceProfile) {
            //     return redirect()->intended('/merchant/profile/create');
            // }
            return redirect()->intended('/dashboard');
        }

        // Consumer/Client redirect
        return redirect()->intended('/home');
    }
}
