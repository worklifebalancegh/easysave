<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use App\Models\AccountReview;
use App\Models\KycReview;
use Illuminate\Validation\ValidationException;
use App\Services\CustomerReviewService;

class CustomerController extends Controller
{
    //
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in([
                'pending', 'approved', 'rejected', 'suspended'
            ])],
            'kyc' => ['nullable', Rule::in([
                'unverified', 'pending', 'verified', 'rejected'
            ])],
            'search' => ['nullable', 'string', 'max:150'],
        ]);

        $customers = User::role('customer')
            ->with('customerProfile')
            ->when(
                $filters['status'] ?? null,
                fn ($query, $status) =>
                    $query->where('account_status', $status)
            )
            ->when(
                $filters['kyc'] ?? null,
                fn ($query, $kyc) =>
                    $query->whereHas(
                        'customerProfile',
                        fn ($profile) =>
                            $profile->where('kyc_status', $kyc)
                    )
            )
            ->when(
                $filters['search'] ?? null,
                function ($query, $search) {
                    $query->where(function ($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%")
                          ->orWhere('email', 'like', "%{$search}%");
                    });
                }
            )
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.customers.index', compact('customers'));
    }




    public function show(User $customer): View
    {
        $this->ensureCustomer($customer);

        $customer->load([
            'customerProfile',
            'accountReviews.reviewer',
        ]);

        $profile = $customer->customerProfile;

        $documents = $profile
            ? $profile->kycDocuments()
                ->where('submission_id', $profile->kyc_submission_id)
                ->get()
            : collect();

        $kycReviews = $profile
            ? $profile->kycReviews()
                ->with('reviewer')
                ->latest()
                ->get()
            : collect();

        return view('admin.customers.show', compact(
            'customer',
            'profile',
            'documents',
            'kycReviews'
        ));
    }




    // public function approve(User $customer): RedirectResponse
    // {
    //     return $this->reviewAccount($customer, 'approved');
    // }

    public function approve(
        User $customer,
        CustomerReviewService $reviews
    ): RedirectResponse {
        $reviews->reviewAccount(
            $customer,
            auth()->user(),
            'approved'
        );

        return back()->with(
            'success',
            'Customer account approved successfully.'
        );
    }



    // public function reject(
    //     Request $request,
    //     User $customer
    // ): RedirectResponse {
    //     $data = $request->validate([
    //         'reason' => ['required', 'string', 'min:10', 'max:1000'],
    //     ]);
    //
    //     return $this->reviewAccount(
    //         $customer,
    //         'rejected',
    //         $data['reason']
    //     );
    // }

    public function reject(
        Request $request,
        User $customer,
        CustomerReviewService $reviews
    ): RedirectResponse {
        $data = $request->validate([
            'reason' => [
                'required',
                'string',
                'min:10',
                'max:1000',
            ],
        ]);

        $reviews->reviewAccount(
            $customer,
            $request->user(),
            'rejected',
            $data['reason']
        );

        return back()->with(
            'success',
            'Customer account rejected.'
        );
    }

    // private function reviewAccount(
    //     User $customer,
    //     string $decision,
    //     ?string $reason = null
    // ): RedirectResponse {
    //     $this->ensureCustomer($customer);
    //
    //     DB::transaction(function () use ($customer, $decision, $reason) {
    //         $lockedCustomer = User::query()
    //             ->lockForUpdate()
    //             ->findOrFail($customer->id);
    //
    //         abort_unless(
    //             $lockedCustomer->account_status === 'pending',
    //             409,
    //             'Only pending accounts can be reviewed.'
    //         );
    //
    //         abort_unless(
    //             $lockedCustomer->customerProfile()->exists(),
    //             422,
    //             'The customer must complete onboarding first.'
    //         );
    //
    //         $previousStatus = $lockedCustomer->account_status;
    //
    //         $lockedCustomer->forceFill([
    //             'account_status' => $decision,
    //             'account_approved_at' =>
    //                 $decision === 'approved' ? now() : null,
    //             'account_approved_by' =>
    //                 $decision === 'approved' ? auth()->id() : null,
    //         ])->save();
    //
    //         AccountReview::create([
    //             'user_id' => $lockedCustomer->id,
    //             'reviewed_by' => auth()->id(),
    //             'previous_status' => $previousStatus,
    //             'new_status' => $decision,
    //             'reason' => $reason,
    //         ]);
    //     });
    //
    //     return back()->with(
    //         'success',
    //         'Customer account review completed successfully.'
    //     );
    // }


    public function updateKyc(
        Request $request,
        User $customer,
        CustomerReviewService $reviews
    ): RedirectResponse {
        $data = $request->validate([
            'submission_id' => ['required', 'uuid'],
            'status' => [
                'required',
                Rule::in(['verified', 'rejected']),
            ],
            'reason' => [
                Rule::requiredIf(
                    $request->input('status') === 'rejected'
                ),
                'nullable',
                'string',
                'min:10',
                'max:1000',
            ],
        ]);

        $reviews->reviewKyc(
            $customer,
            $request->user(),
            $data['submission_id'],
            $data['status'],
            $data['reason'] ?? null
        );

        return back()->with(
            'success',
            'KYC review completed successfully.'
        );
    }


    // public function updateKyc(
    //     Request $request,
    //     User $customer
    // ): RedirectResponse {
    //     $this->ensureCustomer($customer);
    //
    //     $data = $request->validate([
    //         'submission_id' => ['required', 'uuid'],
    //         'status' => [
    //             'required',
    //             Rule::in(['verified', 'rejected']),
    //         ],
    //         'reason' => [
    //             Rule::requiredIf(
    //                 $request->input('status') === 'rejected'
    //             ),
    //             'nullable',
    //             'string',
    //             'min:10',
    //             'max:1000',
    //         ],
    //     ]);
    //
    //     DB::transaction(function () use ($customer, $data) {
    //         $profile = $customer->customerProfile()
    //             ->lockForUpdate()
    //             ->firstOrFail();
    //
    //         abort_unless(
    //             $profile->kyc_status === 'pending',
    //             409,
    //             'KYC is not awaiting review.'
    //         );
    //
    //         abort_unless(
    //             $profile->kyc_submission_id === $data['submission_id'],
    //             409,
    //             'The submission has changed. Reload the review.'
    //         );
    //
    //         $documentTypes = $profile->kycDocuments()
    //             ->where('submission_id', $data['submission_id'])
    //             ->pluck('document_type')
    //             ->all();
    //
    //         abort_unless(
    //             in_array('ghana_card_front', $documentTypes, true)
    //             && in_array('ghana_card_back', $documentTypes, true),
    //             422,
    //             'Required identity documents are missing.'
    //         );
    //
    //         $previousStatus = $profile->kyc_status;
    //         $verified = $data['status'] === 'verified';
    //
    //         $profile->forceFill([
    //             'kyc_status' => $data['status'],
    //             'kyc_verified_at' => $verified ? now() : null,
    //             'kyc_verified_by' => $verified ? auth()->id() : null,
    //             'kyc_rejection_reason' =>
    //                 $verified ? null : $data['reason'],
    //         ])->save();
    //
    //         KycReview::create([
    //             'customer_profile_id' => $profile->id,
    //             'reviewed_by' => auth()->id(),
    //             'submission_id' => $data['submission_id'],
    //             'previous_status' => $previousStatus,
    //             'new_status' => $data['status'],
    //             'reason' => $data['reason'] ?? null,
    //         ]);
    //     });
    //
    //     return back()->with(
    //         'success',
    //         'KYC review decision recorded.'
    //     );
    // }



    private function ensureCustomer(User $customer): void
    {
        abort_unless($customer->hasRole('customer'), 404);

        // Prevent administrative accounts from being modified
        // through customer management.
        abort_if($customer->hasRole('admin'), 403);
    }

}
