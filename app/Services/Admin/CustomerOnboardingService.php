<?php

namespace App\Services\Admin;

use App\Models\AdminAuditLog;
use App\Models\AssistedSavingsEnrollment;
use App\Models\SavingsChallenge;
use App\Models\SavingsProduct;
use App\Models\User;
use App\Services\SavingsChallengeService;
use App\Services\SavingsScheduleFingerprint;
use App\Services\SavingsScheduleService;
use App\Support\StaffAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class CustomerOnboardingService
{
    public function __construct(
        private SavingsScheduleService $calculator,
        private SavingsScheduleFingerprint $fingerprint,
        private SavingsChallengeService $challenges,
    ) {}

    public function assertOfficer(User $actor): void
    {
        abort_unless((StaffAccess::isOwner($actor) || StaffAccess::isOperator($actor))
            && $actor->is_active && $actor->hasVerifiedEmail() && !$actor->must_change_password
            && $actor->can('customers.onboard'), 403);
    }

    public function assertCustomer(User $customer): void
    {
        abort_unless($customer->hasRole('customer') && !$customer->hasAnyRole(['admin', 'staff'])
            && $customer->staff_access_version === null, 404);
    }

    public function canAccept(User $customer): bool
    {
        return $customer->is_active && $customer->hasVerifiedEmail()
            && !$customer->must_change_password && $customer->account_status === 'approved'
            && $customer->customerProfile?->kyc_status === 'verified';
    }

    public function register(Request $request): User
    {
        $this->assertOfficer($request->user());
        $email = $request->input('email');
        if (is_string($email)) $request->merge(['email' => Str::lower(trim($email))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'phone' => ['required', 'string', 'regex:/^[0-9]{10}$/D', Rule::unique('users', 'phone')],
            'residential_address' => ['required', 'string', 'max:1000'],
            'city' => ['required', 'string', 'max:100'],
            'region' => ['required', 'string', 'max:100'],
            'confirmed_customer_request' => ['accepted'],
        ]);

        try {
            return DB::transaction(function () use ($request, $data) {
                $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
                $this->assertOfficer($actor);
                $customer = new User();
                $customer->forceFill([
                    'name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'],
                    'password' => Hash::make(Str::random(64)), 'email_verified_at' => null,
                    'is_active' => true, 'account_status' => 'pending', 'must_change_password' => false,
                    'onboarded_by_staff_id' => $actor->id,
                ])->save();
                $customer->assignRole(Role::findOrCreate('customer', 'web'));
                $customer->customerProfile()->create([
                    'residential_address' => $data['residential_address'],
                    'city' => $data['city'], 'region' => $data['region'], 'kyc_status' => 'unverified',
                ]);
                $this->audit($request, $customer, 'customer.assisted_registered', 'user', $customer->id, [
                    'account_status' => 'pending', 'kyc_status' => 'unverified', 'email_verified' => false,
                ]);
                return $customer;
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            if (User::query()->where('email', $data['email'])->orWhere('phone', $data['phone'])->exists()) {
                throw ValidationException::withMessages(['email' => 'An account already exists with this email or phone. Search for the existing customer.']);
            }
            throw $e;
        }
    }

    public function invite(Request $request, User $customer): bool
    {
        $this->assertOfficer($request->user());
        $customer->refresh();
        $this->assertCustomer($customer);
        abort_unless($customer->onboarded_by_staff_id && $customer->is_active
            && !$customer->hasVerifiedEmail() && in_array($customer->account_status, ['pending', 'approved'], true), 422,
            'Password setup links from this center are only for active, unverified assisted accounts.');
        $this->audit($request, $customer, 'customer.assisted_invite_requested', 'user', $customer->id, []);
        try {
            return Password::broker()->sendResetLink(['email' => $customer->email]) === Password::RESET_LINK_SENT;
        } catch (\Throwable) {
            return false;
        }
    }

    public function prepare(Request $request, User $customer): AssistedSavingsEnrollment
    {
        $this->assertOfficer($request->user());
        $this->assertCustomer($customer);
        $data = $request->validate([
            'savings_product_id' => ['required', 'integer', Rule::exists('savings_products', 'id')],
            'name' => ['nullable', 'string', 'max:150'],
            'amount' => ['required', 'string', 'regex:/^\d{1,13}(?:\.\d{1,2})?$/D'],
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:' . now('Africa/Accra')->toDateString()],
            'confirmed_plan_request' => ['accepted'],
        ]);
        $data['amount'] = bcadd($data['amount'], '0', 2);

        return DB::transaction(function () use ($request, $customer, $data) {
            $product = SavingsProduct::query()->lockForUpdate()->findOrFail($data['savings_product_id']);
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            $this->assertOfficer($actor);
            $customer = User::query()->lockForUpdate()->findOrFail($customer->id);
            $this->assertCustomer($customer);
            abort_unless($customer->is_active && in_array($customer->account_status, ['pending', 'approved'], true), 422, 'Customer account is not eligible for a prepared plan.');
            $agreement = $product->publishedAgreement()->first();
            if ($product->status !== 'active' || !$agreement) {
                throw ValidationException::withMessages(['savings_product_id' => 'Choose an active product with a published agreement.']);
            }
            if (AssistedSavingsEnrollment::query()->where('user_id', $customer->id)
                ->where('savings_product_id', $product->id)->where('active_slot', 1)->exists()) {
                throw ValidationException::withMessages(['savings_product_id' => 'An open prepared plan already exists for this product. Cancel it before preparing another.']);
            }
            $schedule = $this->calculator->generate($product, $data['amount'], $data['start_date']);
            $draft = new AssistedSavingsEnrollment();
            $draft->forceFill([
                'user_id' => $customer->id, 'prepared_by' => $actor->id,
                'savings_product_id' => $product->id, 'savings_product_agreement_id' => $agreement->id,
                'product_version' => $product->version, 'agreement_hash' => $agreement->content_hash,
                'schedule_hash' => $this->fingerprint->fromGenerated($schedule['schedules']),
                'name' => $data['name'] ?? null, 'amount' => $data['amount'],
                'target_amount' => $schedule['target_amount'], 'start_date' => $schedule['start_date'],
                'end_date' => $schedule['end_date'], 'status' => 'awaiting_acceptance', 'active_slot' => 1,
            ])->save();
            $this->audit($request, $customer, 'customer.assisted_plan_prepared', 'assisted_savings_enrollment', $draft->id,
                ['product_id' => $product->id, 'target_amount' => $draft->target_amount, 'status' => $draft->status]);
            return $draft;
        }, 3);
    }

    // Render only an unchanged plan; the existing enrollment service rechecks the same evidence at acceptance.
    public function review(AssistedSavingsEnrollment $draft): ?array
    {
        if ($draft->status !== 'awaiting_acceptance'
            || $draft->start_date->toDateString() < now('Africa/Accra')->toDateString()) return null;
        $product = SavingsProduct::query()->find($draft->savings_product_id);
        $agreement = $product?->publishedAgreement()->first();
        if (!$product || $product->status !== 'active' || $product->version !== $draft->product_version
            || !$agreement || (int) $agreement->id !== (int) $draft->savings_product_agreement_id
            || !hash_equals((string) $draft->agreement_hash, (string) $agreement->content_hash)) return null;

        try {
            $schedule = $this->calculator->generate($product, $draft->amount, $draft->start_date->toDateString());
        } catch (ValidationException|\InvalidArgumentException) {
            return null;
        }
        if (!hash_equals($draft->schedule_hash, $this->fingerprint->fromGenerated($schedule['schedules']))) return null;
        return compact('product', 'agreement', 'schedule');
    }

    public function accept(Request $request, AssistedSavingsEnrollment $draft): SavingsChallenge
    {
        $request->validate(['accept_terms' => ['accepted']]);
        return DB::transaction(function () use ($request, $draft) {
            $draft = AssistedSavingsEnrollment::query()->lockForUpdate()->findOrFail($draft->id);
            abort_unless((int) $draft->user_id === (int) $request->user()->id, 404);
            $product = SavingsProduct::query()->lockForUpdate()->findOrFail($draft->savings_product_id);
            $customer = User::query()->lockForUpdate()->findOrFail($draft->user_id);
            $this->assertCustomer($customer);
            $customer->setRelation('customerProfile', $customer->customerProfile()->lockForUpdate()->first());
            abort_unless($this->canAccept($customer), 403, 'Complete account approval and identity verification first.');
            abort_unless($this->review($draft) !== null, 409, 'This prepared plan is no longer current. Ask EasySaveGH to prepare a new plan.');
            $challenge = $this->challenges->createWithAcceptance($customer, $product, [
                'product_version' => $draft->product_version, 'agreement_id' => $draft->savings_product_agreement_id,
                'agreement_hash' => $draft->agreement_hash, 'schedule_hash' => $draft->schedule_hash,
                'amount' => $draft->amount, 'start_date' => $draft->start_date->toDateString(), 'name' => $draft->name,
            ], $request->ip(), $request->userAgent());
            $draft->forceFill(['status' => 'accepted', 'active_slot' => null, 'savings_challenge_id' => $challenge->id, 'resolved_at' => now()])->save();
            return $challenge;
        }, 3);
    }

    public function resolve(Request $request, AssistedSavingsEnrollment $draft, bool $byOfficer): void
    {
        DB::transaction(function () use ($request, $draft, $byOfficer) {
            $draft = AssistedSavingsEnrollment::query()->lockForUpdate()->findOrFail($draft->id);
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            if ($byOfficer) {
                $this->assertOfficer($actor);
            } else {
                $this->assertCustomer($actor);
                abort_unless((int) $draft->user_id === (int) $actor->id && $actor->is_active && $actor->hasVerifiedEmail(), 404);
            }
            abort_unless($draft->status === 'awaiting_acceptance', 409, 'This plan has already been resolved.');
            $draft->forceFill(['status' => $byOfficer ? 'cancelled' : 'declined', 'active_slot' => null, 'resolved_at' => now()])->save();
            if ($byOfficer) {
                $this->audit($request, $draft->customer, 'customer.assisted_plan_cancelled', 'assisted_savings_enrollment', $draft->id, ['status' => 'cancelled']);
            }
        }, 3);
    }

    private function audit(Request $request, User $customer, string $action, string $entity, int $id, array $values): void
    {
        AdminAuditLog::create([
            'actor_id' => $request->user()->id, 'subject_user_id' => $customer->id,
            'action' => $action, 'entity_type' => $entity, 'entity_id' => $id,
            'old_values' => [], 'new_values' => $values,
            'ip_address' => $request->ip(), 'user_agent' => $request->userAgent(),
        ]);
    }
}
