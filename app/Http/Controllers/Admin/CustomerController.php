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
use App\Services\Admin\CustomerOverviewService;
use Illuminate\Http\Response;
use App\Services\Admin\CustomerRestrictionService;

class CustomerController extends Controller
{
    //
    public function index(Request $request)
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in([
                'pending', 'approved', 'rejected', 'suspended',
            ])],

            'kyc' => ['nullable', Rule::in([
                'unverified', 'pending', 'verified', 'rejected',
            ])],

            'access' => ['nullable', Rule::in([
                'enabled', 'disabled',
            ])],

            'search' => ['nullable', 'string', 'max:150'],

            'registered_from' => [
                'nullable',
                'date_format:Y-m-d',
            ],

            'registered_to' => [
                'nullable',
                'date_format:Y-m-d',
                'after_or_equal:registered_from',
            ],

            'sort' => ['nullable', Rule::in([
                'newest', 'oldest', 'name',
            ])],
        ]);

        $base = User::role('customer')
            ->whereDoesntHave(
                'roles',
                fn ($query) => $query->where('name', 'admin')
            );

        $query = (clone $base)->with([
            'customerProfile:id,user_id,kyc_status,city,region',
        ]);

        $query->when(
            $filters['status'] ?? null,
            fn ($q, $status) =>
                $q->where('account_status', $status)
        );

        $query->when(
            $filters['kyc'] ?? null,
            function ($q, $status) {

                $q->where(function ($nested) use ($status) {

                    $nested->whereHas(
                        'customerProfile',
                        fn ($profile) =>
                            $profile->where('kyc_status', $status)
                    );

                    if ($status === 'unverified') {
                        $nested->orWhereDoesntHave(
                            'customerProfile'
                        );
                    }
                });
            }
        );

        $query->when(
            $filters['access'] ?? null,
            fn ($q, $access) =>
                $q->where('is_active', $access === 'enabled')
        );

        $query->when(
            $filters['search'] ?? null,
            function ($q, $search) {

                $search = trim($search);

                $q->where(function ($nested) use ($search) {

                    $nested
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");

                    if (
                        ctype_digit($search)
                        && strlen($search) <= 18
                    ) {
                        $nested->orWhere('id', (int) $search);
                    }
                });
            }
        );

        if (!empty($filters['registered_from'])) {

            $query->where(
                'created_at',
                '>=',
                \Carbon\CarbonImmutable::parse(
                    $filters['registered_from'],
                    'Africa/Accra'
                )->startOfDay()->utc()
            );
        }

        if (!empty($filters['registered_to'])) {

            $query->where(
                'created_at',
                '<',
                \Carbon\CarbonImmutable::parse(
                    $filters['registered_to'],
                    'Africa/Accra'
                )->addDay()->startOfDay()->utc()
            );
        }

        match ($filters['sort'] ?? 'newest') {
            'oldest' => $query->orderBy('created_at')->orderBy('id'),
            'name' => $query->orderBy('name')->orderBy('id'),
            default => $query->latest('created_at')->latest('id'),
        };

        $customers = $query->paginate(20)->withQueryString();

        $summary = [
            'total' => (clone $base)->count(),

            'approved' => (clone $base)
                ->where('account_status', 'approved')
                ->count(),

            'pending' => (clone $base)
                ->where('account_status', 'pending')
                ->count(),

            'suspended' => (clone $base)
                ->where('account_status', 'suspended')
                ->count(),

            'verified' => (clone $base)
                ->whereHas(
                    'customerProfile',
                    fn ($q) => $q->where('kyc_status', 'verified')
                )
                ->count(),
        ];

        return response()
            ->view('admin.customers.index', compact(
                'customers',
                'summary',
                'filters'
            ))
            ->header('Cache-Control', 'private, no-store');
    }




    public function show(
        Request $request,
        User $customer,
        CustomerOverviewService $overview
    ): Response {

        $this->ensureCustomer($customer);

        $validated = $request->validate([
            'tab' => ['nullable', Rule::in([
                'overview',
                'savings',
                'payments',
                'services',
                'history',
            ])],
        ]);

        $data = $overview->get(
            $request->user(),
            $customer,
            $validated['tab'] ?? 'overview'
        );

        return response()
            ->view('admin.customers.show', [
                'customer' => $customer,
                ...$data,
            ])
            ->header('Cache-Control', 'private, no-store');
    }




    public function review(
        Request $request,
        User $customer
    ): Response {

        $this->ensureCustomer($customer);

        $actor = $request->user();

        abort_unless(
            $actor->canAny([
                'customers.approve',
                'customers.reject',
                'kyc.review',
                'kyc.documents.view',
            ]),
            403
        );

        $customer->load('customerProfile');

        $profile = $customer->customerProfile;

        $documents = collect();
        $kycReviews = collect();

        $customer->setRelation('accountReviews', collect());

        if ($actor->canAny([
            'customers.approve',
            'customers.reject',
        ])) {

            $customer->load('accountReviews.reviewer');
        }

        if (
            $profile
            && $profile->kyc_submission_id
            && $actor->can('kyc.documents.view')
        ) {

            $documents = $profile->kycDocuments()
                ->where(
                    'submission_id',
                    $profile->kyc_submission_id
                )
                ->get();
        }

        if ($profile && $actor->can('kyc.review')) {

            $kycReviews = $profile->kycReviews()
                ->with('reviewer')
                ->latest()
                ->get();
        }

        return response()
            ->view('admin.customers.review', compact(
                'customer',
                'profile',
                'documents',
                'kycReviews'
            ))
            ->header('Cache-Control', 'private, no-store');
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

        abort_unless(
            $request->user()->can('kyc.review')
            && $request->user()->can('kyc.documents.view'),
            403
        );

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



    private function ensureCustomer(User $customer): void
    {
        abort_unless($customer->hasRole('customer'), 404);

        // Prevent administrative accounts from being modified
        // through customer management.
        abort_if($customer->hasRole('admin'), 403);
    }


    public function suspend(
        Request $request,
        User $customer,
        CustomerRestrictionService $service
    ): RedirectResponse {

        $this->ensureCustomer($customer);

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:20', 'max:1000'],
            'confirmed' => ['accepted'],
        ]);

        $service->suspend(
            $customer,
            $request->user(),
            $data['reason']
        );

        return back()->with(
            'success',
            'Customer account suspended successfully.'
        );
    }

    public function reinstate(
        Request $request,
        User $customer,
        CustomerRestrictionService $service
    ): RedirectResponse {

        $this->ensureCustomer($customer);

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:20', 'max:1000'],
            'confirmed' => ['accepted'],
        ]);

        $service->reinstate(
            $customer,
            $request->user(),
            $data['reason']
        );

        return back()->with(
            'success',
            'Customer account reinstated successfully.'
        );
    }




}
