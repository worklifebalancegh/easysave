<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\AssistedSavingsEnrollment;
use App\Services\Admin\CustomerOnboardingService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AssistedEnrollmentController extends Controller
{
    public function index(Request $request, CustomerOnboardingService $service)
    {
        $customer = $request->user();
        $service->assertCustomer($customer);
        $drafts = AssistedSavingsEnrollment::query()->where('user_id', $customer->id)
            ->with(['product:id,name', 'challenge:id,challenge_code'])->latest('id')->paginate(15);
        return response()->view('customer.onboarding.index', ['drafts' => $drafts, 'eligible' => $service->canAccept($customer)])
            ->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, AssistedSavingsEnrollment $draft, CustomerOnboardingService $service)
    {
        abort_unless((int) $draft->user_id === (int) $request->user()->id, 404);
        $service->assertCustomer($request->user());
        $review = $service->review($draft);
        $eligible = $service->canAccept($request->user());
        $token = null;
        if ($review && $eligible) {
            $token = (string) Str::uuid();
            $request->session()->put('assisted_preview.' . $draft->id, [
                'token' => $token, 'user_id' => $request->user()->id,
                'schedule_hash' => $draft->schedule_hash, 'agreement_hash' => $draft->agreement_hash,
                'created_at' => now()->timestamp,
            ]);
        }
        return response()->view('customer.onboarding.show', [
            'draft' => $draft, 'review' => $review, 'eligible' => $eligible, 'token' => $token,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function accept(Request $request, AssistedSavingsEnrollment $draft, CustomerOnboardingService $service)
    {
        abort_unless((int) $draft->user_id === (int) $request->user()->id, 404);
        $data = $request->validate(['review_token' => ['required', 'uuid'], 'accept_terms' => ['accepted']]);
        $key = 'assisted_preview.' . $draft->id;
        $preview = $request->session()->get($key);
        if (!$preview || (int) $preview['user_id'] !== (int) $request->user()->id
            || !hash_equals($preview['token'], $data['review_token'])
            || !hash_equals($preview['schedule_hash'], $draft->schedule_hash)
            || !hash_equals($preview['agreement_hash'], $draft->agreement_hash)
            || now()->timestamp - $preview['created_at'] > 1800) {
            throw ValidationException::withMessages(['review_token' => 'Review the savings plan again before confirming.']);
        }
        $challenge = $service->accept($request, $draft);
        $request->session()->forget($key);
        return redirect()->route('customer.savings.show', $challenge)
            ->with('success', 'Savings enrollment submitted for administrative approval.');
    }

    public function decline(Request $request, AssistedSavingsEnrollment $draft, CustomerOnboardingService $service)
    {
        $service->resolve($request, $draft, false);
        return redirect()->route('customer.onboarding.index')->with('success', 'Prepared plan declined. No savings challenge was created.');
    }
}
