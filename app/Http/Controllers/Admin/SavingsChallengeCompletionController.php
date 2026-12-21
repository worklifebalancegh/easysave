<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SavingsChallenge;
use App\Services\Savings\ManualSavingsCompletionService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;

class SavingsChallengeCompletionController extends Controller
{
    public function store(
        Request $request,
        SavingsChallenge $challenge,
        ManualSavingsCompletionService $service
    ): RedirectResponse {

        $validated = $request->validate([
            'reason' => [
                'required',
                'string',
                'min:20',
                'max:1000',
            ],

            'confirm_completion' => [
                'required',
                'accepted',
            ],
        ]);

        $service->complete(
            $request->user(),
            $challenge,
            $validated['reason']
        );

        return back()->with(
            'success',
            'Savings challenge has been successfully completed.'
        );
    }
}
