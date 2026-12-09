<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerBeneficiaryController extends Controller
{
    //
    public function index(
        Request $request,
        User $customer
    ): View {

        abort_unless(
            $request->user()->can(
                'customer-beneficiaries.view'
            ),
            403
        );

        abort_unless(
            $customer->hasRole('customer'),
            404
        );

        $customer->load('customerProfile');

        $current = $customer
            ->currentBeneficiaryNomination()
            ->with('beneficiaries')
            ->first();

        $history = $customer
            ->beneficiaryNominations()
            ->with('beneficiaries')
            ->orderByDesc('version')
            ->paginate(10);

        return view(
            'admin.customers.beneficiaries',
            compact(
                'customer',
                'current',
                'history'
            )
        );
    }
    
}
