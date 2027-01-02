<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;

class StaffAccess
{
    public static function isOwner(User $user): bool
    {
        return $user->hasRole('admin') && !$user->hasAnyRole(['customer','staff']) && $user->staff_access_version === null;
    }

    public static function isManaged(User $user): bool
    {
        return $user->staff_access_version !== null;
    }

    public static function isOperator(User $user): bool
    {
        if (!self::isManaged($user) || !$user->hasRole('staff') || $user->hasAnyRole(['admin','customer'])) return false;
        $roles = $user->getRoleNames()->all();
        return count($roles) === 2 && count(array_intersect($roles, array_keys(config('staff.roles', [])))) === 1;
    }

    public static function isStaff(User $user): bool
    {
        return self::isOperator($user) || (
            !self::isManaged($user) && !$user->hasAnyRole(['admin','customer'])
            && $user->hasAnyRole(array_keys(config('staff.roles', [])))
        );
    }

    public static function finishLogin(Request $request)
    {
        $user = $request->user();
        if (self::isManaged($user)) {
            if (!self::isOperator($user) || !$user->is_active) {
                auth()->guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                abort(403);
            }
            $request->session()->put('staff_access_version', (string) $user->staff_access_version);
        }
        if (self::isStaff($user)) {
            return redirect()->route('staff.home');
        }
        return null;
    }

    public static function links(User $user): array
    {
        $items = [
            ['Management Dashboard','admin.dashboard','admin.dashboard.view'],
            ['Customers','admin.customers.index','customers.view'],
            ['Onboarding center','admin.onboarding.index','customers.onboard'],
            ['SMS reminders','admin.savings-reminders.index','savings-reminders.send'],
            ['Savings Operations','admin.savings-operations.index','savings-challenges.view'],
            ['Payments','admin.payments.index','payments.view'],
            ['Record customer payment','admin.payments.record.index','payments.record'],
            ['Finance Dashboard','admin.finance.index','finance.dashboard.view'],
            ['Ledger','admin.finance.ledger','finance.ledger.view'],
            ['Customer balances','admin.finance.customers','finance.customer-balances.view'],
            ['Financial exceptions','admin.finance.exceptions.index','finance.reconciliation.view'],
        ];
        $links = [];
        if (self::isOperator($user)) {
            foreach ($items as [$label,$route,$permission]) {
                if ($user->can($permission) && \Illuminate\Support\Facades\Route::has($route)
                    && ($route !== 'admin.payments.record.index' || $user->can('payments.view'))) $links[] = compact('label','route');
            }
        }
        foreach ([
            ['Support','admin.support.index','support.tickets.view',['support_officer','support_manager']],
            ['Payout Operations','admin.savings-payouts.index','savings-payouts.view',[]],
            ['External reconciliation','admin.finance.external.index','finance.external-reconciliation.view',['Finance Recorder','Finance Verifier','Reconciliation Officer','Finance Approver']],
        ] as [$label,$route,$permission,$roles]) {
            if ($user->can($permission) && (!$roles || $user->hasAnyRole($roles))
                && \Illuminate\Support\Facades\Route::has($route)) $links[] = compact('label','route');
        }
        return $links;
    }
}
