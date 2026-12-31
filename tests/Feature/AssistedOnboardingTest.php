<?php

namespace Tests\Feature;

use App\Models\AssistedSavingsEnrollment;
use App\Models\SavingsChallenge;
use App\Models\User;
use App\Services\Admin\CustomerOnboardingService;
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

class AssistedOnboardingTest extends TestCase
{
    private string $original;
    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->original = DB::getDefaultConnection();
        config(['database.connections.onboarding_fixture' => ['driver'=>'sqlite','database'=>':memory:','prefix'=>'']]);
        DB::purge('onboarding_fixture');
        DB::setDefaultConnection('onboarding_fixture');
        foreach ([
            'CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, email TEXT UNIQUE, phone TEXT UNIQUE, password TEXT, email_verified_at TEXT, is_active INTEGER, account_status TEXT, must_change_password INTEGER, staff_access_version TEXT, onboarded_by_staff_id INTEGER, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE customer_profiles (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER UNIQUE, residential_address TEXT, city TEXT, region TEXT, kyc_status TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE roles (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, guard_name TEXT, created_at TEXT, updated_at TEXT, UNIQUE(name,guard_name))',
            'CREATE TABLE permissions (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, guard_name TEXT, created_at TEXT, updated_at TEXT, UNIQUE(name,guard_name))',
            'CREATE TABLE role_has_permissions (permission_id INTEGER, role_id INTEGER, PRIMARY KEY(permission_id,role_id))',
            'CREATE TABLE model_has_roles (role_id INTEGER, model_type TEXT, model_id INTEGER, PRIMARY KEY(role_id,model_type,model_id))',
            'CREATE TABLE model_has_permissions (permission_id INTEGER, model_type TEXT, model_id INTEGER, PRIMARY KEY(permission_id,model_type,model_id))',
            'CREATE TABLE savings_products (id INTEGER PRIMARY KEY, name TEXT, code TEXT, frequency TEXT, amount_rule TEXT, start_rule TEXT, periods INTEGER, minimum_amount DECIMAL(15,2), maximum_amount DECIMAL(15,2), version INTEGER, status TEXT, deleted_at TEXT)',
            'CREATE TABLE savings_product_agreements (id INTEGER PRIMARY KEY, savings_product_id INTEGER, version INTEGER, title TEXT, content TEXT, content_hash TEXT, status TEXT)',
            'CREATE TABLE assisted_savings_enrollments (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, prepared_by INTEGER, savings_product_id INTEGER, savings_product_agreement_id INTEGER, product_version INTEGER, agreement_hash TEXT, schedule_hash TEXT, name TEXT, amount DECIMAL(15,2), target_amount DECIMAL(15,2), start_date TEXT, end_date TEXT, status TEXT, active_slot INTEGER, savings_challenge_id INTEGER UNIQUE, resolved_at TEXT, created_at TEXT, updated_at TEXT, UNIQUE(user_id,savings_product_id,active_slot))',
            'CREATE TABLE savings_challenges (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, savings_product_id INTEGER, challenge_code TEXT UNIQUE, name TEXT, product_snapshot TEXT, base_amount DECIMAL(15,2), target_amount DECIMAL(15,2), total_contributed DECIMAL(15,2), start_date TEXT, end_date TEXT, status TEXT, schedule_hash TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE savings_schedules (id INTEGER PRIMARY KEY AUTOINCREMENT, savings_challenge_id INTEGER, period_number INTEGER, due_date TEXT, expected_amount DECIMAL(15,2), paid_amount DECIMAL(15,2), status TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE savings_challenge_acceptances (id INTEGER PRIMARY KEY AUTOINCREMENT, savings_challenge_id INTEGER UNIQUE, savings_product_agreement_id INTEGER, user_id INTEGER, agreement_hash TEXT, schedule_hash TEXT, accepted_at TEXT, ip_address TEXT, user_agent TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE admin_audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, actor_id INTEGER, subject_user_id INTEGER, entity_type TEXT, entity_id INTEGER, action TEXT, old_values TEXT, new_values TEXT, ip_address TEXT, user_agent TEXT, created_at TEXT, updated_at TEXT)',
        ] as $sql) DB::statement($sql);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Role::findOrCreate('customer','web');
        (new StaffPermissionSeeder())->run();
        $this->officer = new User();
        $this->officer->forceFill(['name'=>'Test officer','email'=>'officer@example.test','phone'=>'0200000001','password'=>Hash::make('test-password-only'),
            'email_verified_at'=>now(),'is_active'=>true,'account_status'=>'pending','must_change_password'=>false,'staff_access_version'=>(string) Str::uuid()])->save();
        $this->officer->assignRole(['staff','customer_onboarding_officer']);
        DB::table('savings_products')->insert(['id'=>1,'name'=>'Test monthly','code'=>'MONTH','frequency'=>'monthly','amount_rule'=>'fixed','start_rule'=>'flexible','periods'=>3,'minimum_amount'=>'10.00','version'=>1,'status'=>'active']);
        DB::table('savings_product_agreements')->insert(['id'=>1,'savings_product_id'=>1,'version'=>1,'title'=>'Test agreement','content'=>'Test terms','content_hash'=>hash('sha256','Test terms'),'status'=>'published']);
    }

    protected function tearDown(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        DB::purge('onboarding_fixture');
        DB::setDefaultConnection($this->original);
        parent::tearDown();
    }

    private function requestAs(User $user, array $data): Request
    {
        $request = Request::create('/test', 'POST', $data);
        $request->setUserResolver(fn () => $user);
        return $request;
    }

    private function service(): CustomerOnboardingService
    {
        return app(CustomerOnboardingService::class);
    }

    private function register(): User
    {
        return $this->service()->register($this->requestAs($this->officer, [
            'name'=>'Test customer','email'=>'customer@example.test','phone'=>'0200000002',
            'city'=>'Accra','region'=>'Greater Accra','residential_address'=>'Test address',
            'confirmed_customer_request'=>'1','account_status'=>'approved','email_verified_at'=>now()->toDateTimeString(),
        ]));
    }

    private function prepare(User $customer): AssistedSavingsEnrollment
    {
        return $this->service()->prepare($this->requestAs($this->officer, [
            'savings_product_id'=>'1','amount'=>'25.00','start_date'=>now('Africa/Accra')->addDays(2)->toDateString(),
            'confirmed_plan_request'=>'1',
        ]), $customer);
    }

    public function test_registration_and_prepare_do_not_approve_account_or_enroll(): void
    {
        self::assertTrue($this->officer->can('customers.onboard'));
        self::assertFalse($this->officer->can('customers.approve'));
        self::assertFalse($this->officer->can('kyc.review'));
        self::assertFalse($this->officer->can('payments.approve'));
        $customer = $this->register();
        self::assertTrue($customer->hasRole('customer'));
        self::assertSame('pending', $customer->account_status);
        self::assertNull($customer->email_verified_at);
        self::assertSame('unverified', $customer->customerProfile->kyc_status);
        self::assertEquals($this->officer->id, $customer->onboarded_by_staff_id);
        $draft = $this->prepare($customer);
        self::assertSame('awaiting_acceptance', $draft->status);
        self::assertSame('75.00', $draft->target_amount);
        self::assertSame(0, SavingsChallenge::count());
        self::assertSame(0, DB::table('savings_challenge_acceptances')->count());
        self::assertSame(2, DB::table('admin_audit_logs')->count());
    }

    public function test_duplicate_open_plan_is_denied(): void
    {
        $customer = $this->register();
        $this->prepare($customer);
        $this->expectException(ValidationException::class);
        $this->prepare($customer);
    }

    public function test_unverified_customer_cannot_accept(): void
    {
        $customer = $this->register();
        $draft = $this->prepare($customer);
        try {
            $this->service()->accept($this->requestAs($customer, ['accept_terms'=>'1']), $draft);
            self::fail('Unverified acceptance allowed');
        } catch (HttpException $e) {
            self::assertSame(403, $e->getStatusCode());
            self::assertSame(0, SavingsChallenge::count());
        }
    }

    public function test_only_customer_acceptance_creates_challenge_and_second_acceptance_is_blocked(): void
    {
        $customer = $this->register();
        $draft = $this->prepare($customer);
        // Fixture only: in the real application these values come from normal approval and KYC workflows.
        DB::table('users')->where('id',$customer->id)->update(['email_verified_at'=>now(),'account_status'=>'approved']);
        DB::table('customer_profiles')->where('user_id',$customer->id)->update(['kyc_status'=>'verified']);
        $customer->refresh();
        try {
            $this->service()->accept($this->requestAs($this->officer, ['accept_terms'=>'1']), $draft);
            self::fail('Staff acceptance allowed');
        } catch (HttpException $e) {
            self::assertSame(404, $e->getStatusCode());
        }
        $challenge = $this->service()->accept($this->requestAs($customer, ['accept_terms'=>'1']), $draft);
        self::assertSame('pending', $challenge->status->value);
        self::assertEquals($challenge->id, $draft->fresh()->savings_challenge_id);
        self::assertSame('accepted', $draft->fresh()->status);
        self::assertSame(3, DB::table('savings_schedules')->count());
        $this->assertDatabaseHas('savings_challenge_acceptances', ['user_id'=>$customer->id,'savings_challenge_id'=>$challenge->id]);
        try {
            $this->service()->accept($this->requestAs($customer, ['accept_terms'=>'1']), $draft);
            self::fail('Repeated acceptance allowed');
        } catch (HttpException $e) {
            self::assertSame(409, $e->getStatusCode());
            self::assertSame(1, SavingsChallenge::count());
        }
    }

    public function test_changed_product_requires_new_prepared_plan(): void
    {
        $draft = $this->prepare($this->register());
        DB::table('savings_products')->where('id',1)->update(['version'=>2]);
        self::assertNull($this->service()->review($draft));
    }
}
