<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ProfileCorrectionRequest;
use App\Services\ProfileCorrectionService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProfileCorrectionController extends Controller
{
    //
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => [
                'nullable',
                Rule::in([
                    'pending',
                    'approved',
                    'rejected',
                ]),
            ],
        ]);

        $corrections = ProfileCorrectionRequest::query()
            ->with('user:id,name,email')
            ->when(
                $filters['status'] ?? null,
                fn ($query, $status) =>
                    $query->where('status', $status)
            )
            ->orderByRaw("
                CASE WHEN status = 'pending'
                    THEN 0 ELSE 1 END
            ")
            ->latest()
            ->paginate(20)
            ->withQueryString();

        $counts = ProfileCorrectionRequest::query()
            ->selectRaw('status, COUNT(*) AS total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return view(
            'admin.customers.corrections.index',
            compact('corrections', 'counts')
        );
    }

    public function show(
        ProfileCorrectionRequest $correction
    ): View {

        $correction->load([
            'user',
            'customerProfile',
            'reviewer',
        ]);

        return view(
            'admin.customers.corrections.show',
            compact('correction')
        );
    }

    public function review(
        Request $request,
        ProfileCorrectionRequest $correction,
        ProfileCorrectionService $service
    ): RedirectResponse {

        $data = $request->validate([
            'decision' => [
                'required',
                Rule::in([
                    'approved',
                    'rejected',
                ]),
            ],

            'notes' => [
                'required',
                'string',
                'min:20',
                'max:2000',
            ],

            'confirm_review' => [
                'required',
                'accepted',
            ],
        ]);

        $service->review(
            $correction,
            $request->user(),
            $data['decision'],
            $data['notes']
        );

        return redirect()
            ->route(
                'admin.profile-corrections.show',
                $correction
            )
            ->with(
                'success',
                'Profile correction decision '
                . 'recorded successfully.'
            );
    }

}
