<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\User;
use App\Models\CustomerProfile;
use Illuminate\View\View;

class DashboardController extends Controller
{
    //
    public function index(): View
    {
        $customers = User::role('customer');

        $stats = [
            'total_customers' => (clone $customers)->count(),

            'pending_accounts' => (clone $customers)
                ->where('account_status', 'pending')
                ->count(),

            'approved_accounts' => (clone $customers)
                ->where('account_status', 'approved')
                ->count(),

            'pending_kyc' => CustomerProfile::query()
                ->whereHas('user', fn ($query) =>
                    $query->role('customer')
                )
                ->where('kyc_status', 'pending')
                ->count(),

            'verified_kyc' => CustomerProfile::query()
                ->whereHas('user', fn ($query) =>
                    $query->role('customer')
                )
                ->where('kyc_status', 'verified')
                ->count(),
        ];

        $recentCustomers = User::role('customer')
            ->with('customerProfile')
            ->latest()
            ->limit(8)
            ->get();

        return view('admin.dashboard', compact(
            'stats',
            'recentCustomers'
        ));
    }
    
}
