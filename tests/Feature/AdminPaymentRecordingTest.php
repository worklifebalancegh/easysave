<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\SavingsChallenge;
use App\Models\User;
use App\Services\ManualPaymentSubmissionService;
use App\Services\ManualPaymentVerificationService;
use App\Services\Finance\FinancialOperationLock;
use Database\Seeders\StaffPermissionSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AdminPaymentRecordingTest extends TestCase
{
    private string $original;
    private User $owner;
    private User $customer;
    private User $recorder;
    private SavingsChallenge $challenge;

    protected function setUp(): void
    {
        parent::setUp();
        $this->original = DB::getDefaultConnection();
        config(['database.connections.recording_fixture' => ['driver'=>'sqlite','database'=>':memory:','prefix'=>'']]);
        DB::purge('recording_fixture');
        DB::setDefaultConnection('recording_fixture');
        foreach ([
            'CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, email TEXT UNIQUE, phone TEXT UNIQUE, password TEXT, email_verified_at TEXT, is_active INTEGER, account_status TEXT, must_change_password INTEGER, staff_access_version TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE customer_profiles (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, kyc_status TEXT)',
            'CREATE TABLE roles (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, guard_name TEXT, created_at TEXT, updated_at TEXT, UNIQUE(name,guard_name))',
            'CREATE TABLE permissions (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, guard_name TEXT, created_at TEXT, updated_at TEXT, UNIQUE(name,guard_name))',
            'CREATE TABLE role_has_permissions (permission_id INTEGER, role_id INTEGER, PRIMARY KEY(permission_id,role_id))',
            'CREATE TABLE model_has_roles (role_id INTEGER, model_type TEXT, model_id INTEGER, PRIMARY KEY(role_id,model_type,model_id))',
            'CREATE TABLE model_has_permissions (permission_id INTEGER, model_type TEXT, model_id INTEGER, PRIMARY KEY(permission_id,model_type,model_id))',
            'CREATE TABLE savings_challenges (id INTEGER PRIMARY KEY, user_id INTEGER, status TEXT, target_amount DECIMAL(15,2), total_contributed DECIMAL(15,2), created_at TEXT, updated_at TEXT)',
            'CREATE TABLE savings_schedules (id INTEGER PRIMARY KEY, savings_challenge_id INTEGER, period_number INTEGER, due_date TEXT, expected_amount DECIMAL(15,2), paid_amount DECIMAL(15,2))',
            'CREATE TABLE payment_destinations (id INTEGER PRIMARY KEY, provider TEXT, is_active INTEGER, verification_status TEXT, verified_at TEXT, currency TEXT)',
            'CREATE TABLE external_financial_accounts (id INTEGER PRIMARY KEY, payment_destination_id INTEGER, status TEXT, account_type TEXT, currency TEXT, verified_at TEXT)',
            'CREATE TABLE payments (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, recorded_by_staff_id INTEGER, savings_challenge_id INTEGER, payment_destination_id INTEGER, payment_code TEXT UNIQUE, method TEXT, amount DECIMAL(15,2), currency TEXT, provider TEXT, sender_phone TEXT, transaction_reference TEXT, customer_paid_at TEXT, customer_note TEXT, status TEXT, submitted_at TEXT, created_at TEXT, updated_at TEXT, UNIQUE(payment_destination_id,transaction_reference))',
            'CREATE TABLE admin_audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, actor_id INTEGER, subject_user_id INTEGER, entity_type TEXT, entity_id INTEGER, action TEXT, old_values TEXT, new_values TEXT, ip_address TEXT, user_agent TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE financial_operation_locks (name TEXT PRIMARY KEY)',
        ] as $sql) DB::statement($sql);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Role::findOrCreate('admin','web');
        Role::findOrCreate('customer','web');
        (new StaffPermissionSeeder())->run();
        $this->owner = $this->user('owner', ['admin']);
        $this->customer = $this->user('customer', ['customer']);
        $this->recorder = $this->user('recorder', ['staff', 'payment_recording_officer'], true);
        DB::table('customer_profiles')->insert(['user_id'=>$this->customer->id,'kyc_status'=>'verified']);
        DB::table('savings_challenges')->insert(['id'=>1,'user_id'=>$this->customer->id,'status'=>'active','target_amount'=>'100.00','total_contributed'=>'0.00']);
        $this->challenge = SavingsChallenge::findOrFail(1);
        DB::table('savings_schedules')->insert(['id'=>1,'savings_challenge_id'=>1,'period_number'=>1,'due_date'=>'2026-12-31','expected_amount'=>'100.00','paid_amount'=>'0.00']);
        DB::table('payment_destinations')->insert(['id'=>1,'provider'=>'mtn','is_active'=>true,'verification_status'=>'verified','verified_at'=>now(),'currency'=>'GHS']);
        DB::table('external_financial_accounts')->insert(['id'=>1,'payment_destination_id'=>1,'status'=>'active','account_type'=>'mobile_money','currency'=>'GHS','verified_at'=>now()]);
        DB::table('financial_operation_locks')->insert(['name'=>FinancialOperationLock::PAYOUT_INTEGRITY]);
    }

    protected function tearDown(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        DB::purge('recording_fixture');
        DB::setDefaultConnection($this->original);
        parent::tearDown();
    }

    private function user(string $name, array $roles, bool $managed = false): User
    {
        $user = new User();
        $user->forceFill(['name'=>$name,'email'=>$name.'@example.test','phone'=>'020000000'.(User::count()+1),
            'password'=>Hash::make('test-only-password'),'email_verified_at'=>now(),'is_active'=>true,
            'account_status'=>'approved','must_change_password'=>false,'staff_access_version'=>$managed ? (string) Str::uuid() : null])->save();
        $user->assignRole($roles);
        return $user;
    }

    private function submit(User $actor, array $overrides = [], bool $onBehalf = true): Payment
    {
        $request = Request::create('/test', 'POST', array_merge([
            'payment_destination_id'=>'1','amount'=>'25.00','sender_phone'=>'0240000000',
            'transaction_reference'=>'TEST-REF-001','confirmed_on_behalf'=>'1',
        ], $overrides));
        $request->setUserResolver(fn () => $actor);
        return app(ManualPaymentSubmissionService::class)->submit($request, $this->challenge, $onBehalf);
    }

    public function test_recorder_creates_pending_claim_with_customer_and_staff_attribution(): void
    {
        self::assertTrue($this->recorder->can('payments.record'));
        self::assertFalse($this->recorder->can('payments.approve'));
        $payment = $this->submit($this->recorder, ['user_id'=>$this->owner->id,'recorded_by_staff_id'=>$this->owner->id,'status'=>'approved']);
        self::assertEquals($this->customer->id, $payment->user_id);
        self::assertEquals($this->recorder->id, $payment->recorded_by_staff_id);
        self::assertSame('pending', $payment->status);
        self::assertSame('0.00', $this->challenge->fresh()->total_contributed);
        $this->assertDatabaseHas('admin_audit_logs', ['actor_id'=>$this->recorder->id,'subject_user_id'=>$this->customer->id,'entity_id'=>$payment->id,'action'=>'payment.recorded_on_behalf']);
    }

    public function test_customer_submission_remains_supported_and_has_no_staff_attribution(): void
    {
        $payment = $this->submit($this->customer, [], false);
        self::assertNull($payment->recorded_by_staff_id);
        self::assertSame('pending', $payment->status);
        self::assertSame(0, DB::table('admin_audit_logs')->count());
    }

    public function test_duplicate_reference_is_rejected_across_submission_channels(): void
    {
        $this->submit($this->customer, [], false);
        try {
            $this->submit($this->recorder, ['transaction_reference'=>' test-ref-001 ']);
            self::fail('Duplicate accepted');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('transaction_reference', $e->errors());
            self::assertSame(1, Payment::count());
        }
    }

    public function test_pending_amount_is_included_in_remaining_limit(): void
    {
        $this->submit($this->recorder, ['amount'=>'80.00']);
        try {
            $this->submit($this->customer, ['amount'=>'21.00','transaction_reference'=>'TEST-REF-002'], false);
            self::fail('Excess accepted');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('amount', $e->errors());
            self::assertSame(1, Payment::count());
        }
    }

    public function test_payment_reviewer_cannot_record_on_behalf(): void
    {
        $reviewer = $this->user('reviewer', ['staff','payment_review_officer'], true);
        try {
            $this->submit($reviewer);
            self::fail('Reviewer accepted as recorder');
        } catch (HttpException $e) {
            self::assertSame(403, $e->getStatusCode());
            self::assertSame(0, Payment::count());
        }
    }

    public function test_owner_cannot_approve_the_claim_they_recorded(): void
    {
        $payment = $this->submit($this->owner);
        try {
            app(ManualPaymentVerificationService::class)->approve($payment, $this->owner);
            self::fail('Self-approval accepted');
        } catch (HttpException $e) {
            self::assertSame(403, $e->getStatusCode());
            self::assertStringContainsString('recorded this payment', $e->getMessage());
            self::assertSame('pending', $payment->fresh()->status);
        }
    }
}
