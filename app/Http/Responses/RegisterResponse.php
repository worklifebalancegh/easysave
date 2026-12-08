<?php

namespace App\Http\Responses;

use Laravel\Fortify\Contracts\RegisterResponse as RegisterResponseContract;

class RegisterResponse implements RegisterResponseContract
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

        if ($user->hasRole('customer')) {
            // Send new user to set up their personal profile
            return redirect()->intended('dashboard')
                ->with('status', 'Welcome! Let\'s set up your personal profile.');
        }

        if ($user->hasRole('admin')) {
            return redirect()->intended('/admin/dashboard');
        }

        // Default redirect for customers/clients
        return redirect()->intended('dashboard')
            ->with('status', 'Welcome to Easy Save Gh!.');
    }
}
