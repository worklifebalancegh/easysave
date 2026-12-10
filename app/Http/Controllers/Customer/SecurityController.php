<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Security\AccountSecurityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Features;

class SecurityController extends Controller
{
    //
    public function index(Request $request)
    {
        $customer = $request->user();

        $twoFactorAvailable = Features::enabled(
            Features::twoFactorAuthentication()
        );

        $sessionManagementAvailable =
            config('session.driver') === 'database';

        $sessions = collect();

        if ($sessionManagementAvailable) {

            $sessions = DB::connection(
                config('session.connection')
            )->table(
                config('session.table', 'sessions')
            )
                ->where('user_id', $customer->id)

                ->where(
                    'last_activity',
                    '>=',
                    now()->subMinutes(
                        (int) config('session.lifetime')
                    )->timestamp
                )

                ->select([
                    'id',
                    'ip_address',
                    'user_agent',
                    'last_activity',
                ])

                ->orderByDesc('last_activity')
                ->limit(30)
                ->get()

                ->map(function ($session) use ($request) {

                    return (object) [

                        'is_current' =>
                            $session->id ===
                            $request->session()->getId(),

                        'device' => Str::limit(
                            $session->user_agent
                                ?: 'Unknown device',
                            160
                        ),

                        'ip_address' =>
                            $session->ip_address,

                        'last_activity' =>
                            \Carbon\Carbon::createFromTimestamp(
                                $session->last_activity,
                                'Africa/Accra'
                            ),
                    ];
                });
        }

        $securityEvents = $customer
            ->securityEvents()
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate(15, ['*'], 'activity_page');

        return response()
            ->view(
                'customer.account.security.index',
                compact(
                    'customer',
                    'sessions',
                    'securityEvents',
                    'twoFactorAvailable',
                    'sessionManagementAvailable'
                )
            )
            ->header(
                'Cache-Control',
                'no-store, private'
            );
    }

    public function twoFactor(Request $request)
    {
        abort_unless(
            Features::enabled(
                Features::twoFactorAuthentication()
            ),
            404
        );

        $customer = $request->user();

        return response()
            ->view(
                'customer.account.security.two-factor',
                compact('customer')
            )
            ->header(
                'Cache-Control',
                'no-store, private'
            )
            ->header(
                'Referrer-Policy',
                'no-referrer'
            );
    }

    public function revokeOtherSessions(
        Request $request,
        AccountSecurityService $security
    ) {

        abort_unless(
            config('session.driver') === 'database',
            409,
            'Session management is unavailable.'
        );

        $request->validate([
            'current_password' => [
                'required',
                'string',
                'current_password:web',
            ],
        ]);

        $customer = $request->user();

        DB::transaction(function () use (
            $customer,
            $request
        ) {

            $lockedUser = User::query()
                ->lockForUpdate()
                ->findOrFail($customer->id);

            if (
                !Hash::check(
                    $request->current_password,
                    $lockedUser->password
                )
            ) {
                throw ValidationException::withMessages([
                    'current_password' =>
                        'Your current password is incorrect.',
                ]);
            }

            $lockedUser->forceFill([
                'remember_token' => Str::random(60),
            ])->save();

            DB::connection(
                config('session.connection')
            )->table(
                config('session.table', 'sessions')
            )
                ->where('user_id', $customer->id)
                ->where(
                    'id',
                    '!=',
                    $request->session()->getId()
                )
                ->delete();

            $customer->setRawAttributes(
                $lockedUser->getAttributes(),
                true
            );
        });

        $request->session()->regenerate();

        $request->session()->forget(
            'auth.password_confirmed_at'
        );

        $security->recordSafely(
            $customer,
            'other_sessions_revoked',
            $request
        );

        return redirect()
            ->route('customer.security.index')
            ->with(
                'success',
                'Your other stored login sessions '
                . 'have been terminated.'
            );
    }
    
}
