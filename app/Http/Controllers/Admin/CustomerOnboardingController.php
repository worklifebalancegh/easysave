<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AssistedSavingsEnrollment;
use App\Models\SavingsProduct;
use App\Models\User;
use App\Services\Admin\CustomerOnboardingService;
use Illuminate\Http\Request;

class CustomerOnboardingController extends Controller
{
    public function index(Request $request, CustomerOnboardingService $service)
    {
        $service->assertOfficer($request->user());
        $data = $request->validate(['search' => ['nullable', 'string', 'min:2', 'max:120']]);
        $search = trim($data['search'] ?? '');
        $customers = User::role('customer')->whereNull('staff_access_version')
            ->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', ['admin', 'staff']))
            ->with('customerProfile:id,user_id,kyc_status')
            ->when($search === '', fn ($q) => $q->whereNotNull('onboarded_by_staff_id'),
                function ($q) use ($search) {
                    $like = '%' . addcslashes($search, '%_\\') . '%';
                    $q->where(fn ($x) => $x->where('name', 'like', $like)->orWhere('email', $search)->orWhere('phone', $search));
                })
            ->latest('id')->paginate(20)->withQueryString();
        return response()->view('admin.onboarding.index', compact('customers', 'search'))->header('Cache-Control', 'private, no-store');
    }

    public function create(Request $request, CustomerOnboardingService $service)
    {
        $service->assertOfficer($request->user());
        return response()->view('admin.onboarding.create')->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, CustomerOnboardingService $service)
    {
        $customer = $service->register($request);
        $sent = $service->invite($request, $customer);
        return redirect()->route('admin.onboarding.show', $customer)->with($sent ? 'success' : 'error',
            $sent ? 'Customer registered. Password setup email requested successfully.' : 'Customer registered, but password setup email was not confirmed sent. Retry from this page.');
    }

    public function show(Request $request, User $customer, CustomerOnboardingService $service)
    {
        $service->assertOfficer($request->user());
        $service->assertCustomer($customer);
        $customer->load('customerProfile:id,user_id,kyc_status');
        $products = SavingsProduct::query()->availableForEnrollment()->orderBy('name')->get();
        $drafts = AssistedSavingsEnrollment::query()->where('user_id', $customer->id)
            ->with(['product:id,name', 'challenge:id,challenge_code'])->latest('id')->paginate(15);
        return response()->view('admin.onboarding.show', compact('customer', 'products', 'drafts'))->header('Cache-Control', 'private, no-store');
    }

    public function invite(Request $request, User $customer, CustomerOnboardingService $service)
    {
        $sent = $service->invite($request, $customer);
        return back()->with($sent ? 'success' : 'error', $sent ? 'Password setup email requested successfully.' : 'Email not confirmed sent. Check mail configuration or wait for the reset throttle.');
    }

    public function prepare(Request $request, User $customer, CustomerOnboardingService $service)
    {
        $service->prepare($request, $customer);
        return redirect()->route('admin.onboarding.show', $customer)->with('success', 'Savings plan prepared. Customer must personally accept it after account and KYC approval.');
    }

    public function cancel(Request $request, AssistedSavingsEnrollment $draft, CustomerOnboardingService $service)
    {
        $service->resolve($request, $draft, true);
        return redirect()->route('admin.onboarding.show', $draft->user_id)->with('success', 'Prepared plan cancelled.');
    }
}
