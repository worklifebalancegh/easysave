<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SavingsChallenge;
use App\Services\Savings\SavingsMaturityService;
use App\Services\Savings\SavingsPayoutEligibilityService;
use Illuminate\Http\Request;

class SavingsMaturityController extends Controller
{
    public function show(
        SavingsChallenge $challenge,
        SavingsPayoutEligibilityService $eligibility
    ) {

        $challenge->load([
            'user:id,name',
            'acceptance.agreement',
            'maturity.recorder:id,name',
            'maturity.confirmer:id,name',
        ]);

        $assessment = $eligibility->assess(
            $challenge
        );

        return response()
            ->view(
                'admin.savings-maturity.show',
                compact('challenge', 'assessment')
            )
            ->header(
                'Cache-Control',
                'private, no-store'
            );
    }

    public function store(
        Request $request,
        SavingsChallenge $challenge,
        SavingsMaturityService $service
    ) {

        $service->record(
            $request->user(),
            $challenge,
            $request->only([
                'maturity_date',
                'contract_reference',
            ])
        );

        return back()->with(
            'success',
            'Maturity date recorded. Independent confirmation required.'
        );
    }

    public function confirm(
        Request $request,
        SavingsChallenge $challenge,
        SavingsMaturityService $service
    ) {

        $request->validate([
            'confirm_contractual_maturity' => [
                'required',
                'accepted',
            ],
        ]);

        $service->confirm(
            $request->user(),
            $challenge
        );

        return back()->with(
            'success',
            'Contractual maturity independently confirmed.'
        );
    }
}
