<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\SavingsChallenge;
use App\Services\SavingsActivationService;
use Illuminate\Validation\Rule;
use App\Enums\SavingsChallengeStatus;

class SavingsChallengeController extends Controller
{
    //
    public function index(Request $request)
    {
        // $status = $request->validate([
        //     'status' => [
        //         'nullable',
        //         'in:pending,active,rejected,completed,cancelled',
        //     ],
        // ])['status'] ?? null;

        $status = $request->validate([
             'status' => [
                 'nullable',
                 Rule::enum(SavingsChallengeStatus::class),
             ],
         ])['status'] ?? null;

        $challenges = SavingsChallenge::query()
            ->with(['user:id,name,email', 'product:id,name'])
            ->when($status, fn ($query) =>
                $query->where('status', $status)
            )
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.savings-challenges.index', compact(
            'challenges'
        ));
    }

    public function show(SavingsChallenge $challenge)
    {
        $challenge->load([
            'user.customerProfile',
            'product',
            'acceptance.agreement',
            'schedules',
        ]);

        return view('admin.savings-challenges.show', compact(
            'challenge'
        ));
    }

    // public function activate(
    //     SavingsChallenge $challenge,
    //     SavingsActivationService $service
    // ) {
    //     $service->activate($challenge, auth()->user());
    //
    //     return back()->with(
    //         'success',
    //         'Savings challenge activated successfully.'
    //     );
    // }

    public function activate(
          Request $request,
          SavingsChallenge $challenge,
          SavingsActivationService $service
      ) {
          $service->approveEnrollment($challenge, $request->user());

          return back()->with(
              'success',
              'Savings challenge enrollment approved. Awaiting initial payment.'
          );
      }


    public function reject(
        Request $request,
        SavingsChallenge $challenge,
        SavingsActivationService $service
    ) {
        $data = $request->validate([
            'reason' => [
                'required',
                'string',
                'min:10',
                'max:1000',
            ],
        ]);

        $service->reject(
            $challenge,
            $request->user(),
            $data['reason']
        );

        return back()->with(
            'success',
            'Savings challenge rejected.'
        );
    }

}
