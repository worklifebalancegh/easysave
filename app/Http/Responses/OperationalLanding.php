<?php

namespace App\Http\Responses;

use App\Models\User;

final class OperationalLanding
{
    public static function path(User $user): string
    {
        if ($user->hasRole('customer')) {
            return $user->customerProfile()->exists()
                ? route('dashboard') : route('onboarding.profile');
        }
        if ($user->hasRole('admin') && $user->can('admin.dashboard.view')) {
            return route('admin.dashboard');
        }
        if ($user->can('savings-payouts.view')) {
            return route('admin.savings-payouts.index');
        }
        if ($user->hasAnyRole(['admin', 'Finance Recorder', 'Finance Verifier', 'Reconciliation Officer', 'Finance Approver'])
            && $user->can('finance.external-reconciliation.view')) {
            return route('admin.finance.external.index');
        }
        if ($user->hasAnyRole(['admin', 'support_officer', 'support_manager']) && $user->can('support.tickets.view')) {
            return route('admin.support.index');
        }
        return route('home');
    }
}
