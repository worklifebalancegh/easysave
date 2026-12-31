<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureAdministrativeAreaAccess;
use App\Models\User;
use App\Services\Admin\StaffManagementService;
use App\Support\StaffAccess;
use Database\Seeders\StaffPermissionSeeder;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class StaffManagementTest extends TestCase
{
    private string $original;

    protected function setUp(): void
    {
        parent::setUp();
        $this->original = DB::getDefaultConnection();
        config(['database.connections.staff_fixture' => ['driver'=>'sqlite','database'=>':memory:','prefix'=>'']]);
        DB::purge('staff_fixture');
        DB::setDefaultConnection('staff_fixture');
        foreach ([
            'CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, email TEXT UNIQUE, phone TEXT UNIQUE, password TEXT, email_verified_at TEXT, is_active INTEGER, account_status TEXT, must_change_password INTEGER, staff_access_version TEXT, remember_token TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE customer_profiles (id INTEGER PRIMARY KEY, user_id INTEGER)',
            'CREATE TABLE roles (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, guard_name TEXT, created_at TEXT, updated_at TEXT, UNIQUE(name,guard_name))',
            'CREATE TABLE permissions (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, guard_name TEXT, created_at TEXT, updated_at TEXT, UNIQUE(name,guard_name))',
            'CREATE TABLE role_has_permissions (permission_id INTEGER, role_id INTEGER, PRIMARY KEY(permission_id,role_id))',
            'CREATE TABLE model_has_roles (role_id INTEGER, model_type TEXT, model_id INTEGER, PRIMARY KEY(role_id,model_type,model_id))',
            'CREATE TABLE model_has_permissions (permission_id INTEGER, model_type TEXT, model_id INTEGER, PRIMARY KEY(permission_id,model_type,model_id))',
            'CREATE TABLE admin_audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, actor_id INTEGER, subject_user_id INTEGER, entity_type TEXT, entity_id INTEGER, action TEXT, old_values TEXT, new_values TEXT, ip_address TEXT, user_agent TEXT, created_at TEXT, updated_at TEXT)',
        ] as $sql) DB::statement($sql);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Role::findOrCreate('admin','web');
        Role::findOrCreate('customer','web');
        (new StaffPermissionSeeder())->run();
    }

    protected function tearDown(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        DB::purge('staff_fixture');
        DB::setDefaultConnection($this->original);
        parent::tearDown();
    }

    private function owner(): User
    {
        $user = new User();
        $user->forceFill([
            'name'=>'Owner','email'=>'owner@example.test','phone'=>'0200000001',
            'password'=>Hash::make('test-password-only'), 'email_verified_at'=>now(),
            'is_active'=>true,'account_status'=>'pending','must_change_password'=>false,
        ])->save();
        $user->assignRole('admin');
        return $user;
    }

    private function createStaff(User $owner, array $overrides = []): User
    {
        return app(StaffManagementService::class)->create($owner, array_merge([
            'name'=>'Officer','email'=>'officer@example.test','phone'=>'0200000002',
            'role'=>'payout_review_officer','permissions'=>['payments.view'],
        ],$overrides));
    }

    public function test_managed_staff_has_one_role_and_only_explicit_additions(): void
    {
        $user = $this->createStaff($this->owner());
        $this->assertTrue(StaffAccess::isOperator($user));
        $this->assertEqualsCanonicalizing(['staff','payout_review_officer'],$user->getRoleNames()->all());
        $this->assertTrue($user->can('savings-payouts.review'));
        $this->assertTrue($user->can('payments.view'));
        $this->assertFalse($user->can('savings-payouts.approve'));
        $this->assertFalse($user->can('payments.approve'));
        $this->assertFalse($user->hasVerifiedEmail());
        $this->assertNotNull($user->staff_access_version);
        $this->assertArrayNotHasKey('staff_access_version',$user->toArray());
        $this->assertSame(1,DB::table('admin_audit_logs')->where('action','staff.created')->count());
    }

    public function test_direct_financial_write_permission_and_owner_role_cannot_be_assigned(): void
    {
        $owner = $this->owner();
        foreach ([['permissions'=>['savings-payouts.approve']], ['role'=>'admin']] as $invalid) {
            try {
                $this->createStaff($owner,$invalid);
                $this->fail('Unsafe assignment accepted.');
            } catch (ValidationException) {
                $this->assertSame(1,User::query()->count());
            }
        }
    }

    public function test_access_changes_rotate_session_marker_and_replace_previous_role(): void
    {
        $owner = $this->owner();
        $staff = $this->createStaff($owner);
        $version = $staff->staff_access_version;
        $service = app(StaffManagementService::class);
        $service->update($owner,$staff,['role'=>'payout_approval_officer','permissions'=>[]]);
        $staff = $staff->fresh();
        $this->assertNotSame($version,$staff->staff_access_version);
        $this->assertTrue($staff->can('savings-payouts.approve'));
        $this->assertFalse($staff->can('savings-payouts.review'));
        $this->assertFalse($staff->can('payments.view'));
        $version = $staff->staff_access_version;
        $service->setActive($owner,$staff,false);
        $this->assertFalse($staff->fresh()->is_active);
        $this->assertNotSame($version,$staff->fresh()->staff_access_version);
        $this->assertSame(3,DB::table('admin_audit_logs')->count());
    }

    public function test_restricted_route_allowlist_does_not_open_owner_only_actions(): void
    {
        $staff = $this->createStaff($this->owner(),['role'=>'operations_viewer','permissions'=>[]]);
        $staff->forceFill(['email_verified_at'=>now()])->save();
        $middleware = new EnsureAdministrativeAreaAccess();
        foreach (['admin.customers.index'=>true,'admin.payments.approve'=>false,'admin.savings-products.update'=>false] as $name=>$allowed) {
            $route = new Route(['GET'],'/test',fn()=>null);
            $route->name($name);
            $request = Request::create('/test');
            $request->setUserResolver(fn()=>$staff);
            $request->setRouteResolver(fn()=>$route);
            try {
                $result = $middleware->handle($request,fn()=>response('allowed'));
                $this->assertTrue($allowed);
                $this->assertSame(200,$result->getStatusCode());
            } catch (HttpException $e) {
                $this->assertFalse($allowed);
                $this->assertSame(403,$e->getStatusCode());
            }
        }
    }

    public function test_owner_is_protected_from_staff_changes(): void
    {
        $owner = $this->owner();
        $this->expectException(HttpException::class);
        app(StaffManagementService::class)->setActive($owner,$owner,false);
    }
}
