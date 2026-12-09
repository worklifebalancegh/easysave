<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\BeneficiaryNomination;
use App\Services\BeneficiaryNominationService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class BeneficiaryController extends Controller
{
    //
    public function index(Request $request): View
    {
        $customer = $request->user();

        $current = $customer
            ->currentBeneficiaryNomination()
            ->with('beneficiaries')
            ->first();

        $history = $customer
            ->beneficiaryNominations()
            ->withCount('beneficiaries')
            ->orderByDesc('version')
            ->paginate(10);

        return view(
            'customer.account.beneficiaries.index',
            compact('current', 'history')
        );
    }

    public function create(Request $request): View
    {
        $current = $request->user()
            ->currentBeneficiaryNomination()
            ->with('beneficiaries')
            ->first();

        $relationships = config(
            'beneficiaries.relationships'
        );

        $initialBeneficiaries = [];

        if ($current && !$current->isRevoked()) {

            $initialBeneficiaries = $current
                ->beneficiaries
                ->map(fn ($beneficiary) => [
                    'full_name' => $beneficiary->full_name,

                    'relationship' =>
                        $beneficiary->relationship,

                    'phone_number' =>
                        $beneficiary->phone_number,

                    'date_of_birth' =>
                        $beneficiary->date_of_birth,

                    'residential_address' =>
                        $beneficiary->residential_address,

                    'allocation_percentage' =>
                        $beneficiary->allocation_percentage,
                ])->values()->all();
        }

        return view(
            'customer.account.beneficiaries.create',
            compact(
                'current',
                'relationships',
                'initialBeneficiaries'
            )
        );
    }

    public function store(
        Request $request,
        BeneficiaryNominationService $service
    ): RedirectResponse {

        $data = $request->validate([
            'beneficiaries' => [
                'required',
                'array',
                'min:1',
                'max:' . config(
                    'beneficiaries.maximum_beneficiaries'
                ),
            ],

            'accept_declaration' => [
                'required',
                'accepted',
            ],

            'expected_version' => [
                'required',
                'integer',
                'min:0',
            ],

            'declaration_version' => [
                'required',
                'string',
                'max:20',
            ],
        ]);

        $service->nominate(
            $request->user(),
            $data['beneficiaries'],
            true,
            (int) $data['expected_version'],
            $data['declaration_version']
        );

        return redirect()
            ->route('customer.beneficiaries.index')
            ->with(
                'success',
                'Your beneficiary nomination '
                . 'has been saved successfully.'
            );
    }

    public function show(
        Request $request,
        BeneficiaryNomination $nomination
    ): View {

        abort_unless(
            (int) $nomination->user_id
                === (int) $request->user()->id,
            404
        );

        $nomination->load('beneficiaries');

        return view(
            'customer.account.beneficiaries.show',
            compact('nomination')
        );
    }

    public function revoke(
        Request $request,
        BeneficiaryNominationService $service
    ): RedirectResponse {

        $data = $request->validate([
            'confirm_revocation' => [
                'required',
                'accepted',
            ],

            'expected_version' => [
                'required',
                'integer',
                'min:1',
            ],
        ]);

        $service->revoke(
            $request->user(),
            true,
            (int) $data['expected_version']
        );

        return redirect()
            ->route('customer.beneficiaries.index')
            ->with(
                'success',
                'Your beneficiary nomination '
                . 'has been withdrawn.'
            );
    }
    
}
