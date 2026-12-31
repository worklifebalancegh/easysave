<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureAdminCustomerManagementAccess;
use App\Models\User;
use App\Services\Admin\CustomerOverviewService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Mockery;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AdminCustomerOverviewTest extends TestCase
{
    private string $originalConnection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalConnection = DB::getDefaultConnection();
        config(['database.connections.admin_customer_fixture' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
            'foreign_key_constraints' => true,
        ]]);
        DB::purge('admin_customer_fixture');
        DB::setDefaultConnection('admin_customer_fixture');

        foreach ([
            'CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT)',
            'CREATE TABLE customer_profiles (id INTEGER PRIMARY KEY, user_id INTEGER, occupation TEXT, city TEXT, region TEXT, kyc_status TEXT)',
            'CREATE TABLE savings_challenges (id INTEGER PRIMARY KEY, user_id INTEGER, name TEXT, challenge_code TEXT)',
            'CREATE TABLE savings_payout_requests (id INTEGER PRIMARY KEY, user_id INTEGER, savings_challenge_id INTEGER, reference TEXT, status TEXT, currency TEXT, net_amount DECIMAL(15,2), requested_at TEXT, assigned_to INTEGER)',
            'CREATE TABLE payout_disbursements (id INTEGER PRIMARY KEY, savings_payout_request_id INTEGER, status TEXT, active_slot INTEGER)',
            'CREATE TABLE support_tickets (id INTEGER PRIMARY KEY, user_id INTEGER, assigned_to INTEGER, ticket_number TEXT, subject TEXT, category TEXT, priority TEXT, status TEXT, last_message_at TEXT)',
            'CREATE TABLE admin_audit_logs (id INTEGER PRIMARY KEY, actor_id INTEGER, subject_user_id INTEGER, action TEXT, entity_type TEXT, entity_id INTEGER, created_at TEXT, old_values TEXT, new_values TEXT, ip_address TEXT, user_agent TEXT)',
        ] as $sql) {
            DB::statement($sql);
        }

        DB::statement("INSERT INTO users VALUES (1,'Officer'),(5,'Customer'),(6,'Other customer')");
        DB::statement("INSERT INTO customer_profiles VALUES (1,5,'Teacher','Accra','Greater Accra','verified')");
        DB::statement("INSERT INTO savings_challenges VALUES (1,5,'Goal','ESG-1'),(2,6,'Other','ESG-2')");
        DB::statement("INSERT INTO savings_payout_requests VALUES (1,5,1,'P-1','processing','GHS',100,'2026-12-30 08:00:00',1),(2,6,2,'P-2','settled','GHS',500,'2026-12-30 08:00:00',1),(3,5,2,'P-3','requested','GHS',999,'2026-12-30 08:00:00',NULL),(4,5,1,'P-4','settled','GHS',200,'2026-12-29 08:00:00',NULL),(5,5,1,'P-5','requested','USD',300,'2026-12-29 08:00:00',NULL)");
        DB::statement("INSERT INTO payout_disbursements VALUES (1,1,'uncertain',1)");
        DB::statement("INSERT INTO support_tickets VALUES (1,5,1,'T-1','Customer query','savings','normal','open','2026-12-30 10:00:00'),(2,6,1,'T-2','Other query','savings','normal','closed','2026-12-30 10:00:00')");
        DB::statement("INSERT INTO admin_audit_logs VALUES (1,1,5,'customer.account.reviewed','user',5,'2026-12-30 10:00:00','{}','{}','private','private'),(2,1,6,'customer.account.reviewed','user',6,'2026-12-30 10:00:00','{}','{}','private','private')");
    }

    protected function tearDown(): void
    {
        DB::purge('admin_customer_fixture');
        DB::setDefaultConnection($this->originalConnection);
        parent::tearDown();
    }

    public function test_payout_tab_is_customer_scoped_and_filtered_without_exposing_snapshots(): void
    {
        $actor = $this->actor(['customers.view', 'savings-payouts.view']);
        $service = app(CustomerOverviewService::class);
        $data = $service->get($actor, $this->customer(), 'payouts');
        $this->assertSame(2, $data['payouts']->total());
        $this->assertSame(2, $data['payoutSummary']['total']);
        $this->assertSame(1, $data['payoutSummary']['settled']);
        $this->assertSame('uncertain', $data['payouts']->first()->activeDisbursement->status->value);
        $this->assertSame('Officer', $data['payouts']->first()->assignedOfficer->name);
        $this->assertArrayNotHasKey('payout_account_snapshot', $data['payouts']->first()->getAttributes());
        $this->assertNull($data['liability']);
        $this->assertArrayNotHasKey('support', $data['tabs']);
        $filtered = $service->get($actor, $this->customer(), 'payouts', ['payout_status' => 'settled']);
        $this->assertSame(1, $filtered['payouts']->total());
        $this->assertSame('P-4', $filtered['payouts']->first()->reference);
        $this->assertSame(2, $filtered['payoutSummary']['total']);
    }

    public function test_support_and_audit_records_are_scoped_and_audit_payloads_not_loaded(): void
    {
        $actor = $this->actor(['customers.view', 'support.tickets.view', 'audit-logs.view']);
        $service = app(CustomerOverviewService::class);
        $support = $service->get($actor, $this->customer(), 'support');
        $this->assertSame(1, $support['tickets']->total());
        $this->assertSame('T-1', $support['tickets']->first()->ticket_number);
        $audit = $service->get($actor, $this->customer(), 'audit');
        $this->assertSame(1, $audit['auditActivity']->total());
        $this->assertSame(5, (int) $audit['auditActivity']->first()->subject_user_id);
        $this->assertArrayNotHasKey('old_values', $audit['auditActivity']->first()->getAttributes());
        $this->assertArrayNotHasKey('ip_address', $audit['auditActivity']->first()->getAttributes());
    }

    public function test_crafted_tab_request_without_permission_is_denied(): void
    {
        $this->expectException(HttpException::class);
        try {
            app(CustomerOverviewService::class)->get($this->actor(['customers.view']), $this->customer(), 'payouts');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
            throw $e;
        }
    }

    public function test_admin_with_outstanding_password_change_is_denied_by_middleware(): void
    {
        $actor = $this->actor(['customers.view']);
        $actor->forceFill(['must_change_password' => true]);
        $request = Request::create('/admin/customers/5');
        $request->setUserResolver(fn () => $actor);
        try {
            app(EnsureAdminCustomerManagementAccess::class)->handle($request, fn () => response('unexpected'));
            $this->fail('Restricted administrator must not be able to reach customer management.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    private function customer(): User
    {
        $user = (new User)->forceFill(['id' => 5]);
        $user->setRelation('roles', new Collection([(new Role)->forceFill(['name' => 'customer', 'guard_name' => 'web'])]));
        return $user;
    }

    private function actor(array $permissions): User
    {
        // Explicit fake permissions: application-wide admin Gate grants everything in the supplied project.
        $actor = Mockery::mock(User::class)->makePartial();
        $actor->shouldReceive('hasRole')->with('admin')->andReturn(true);
        $actor->shouldReceive('can')->andReturnUsing(fn ($permission) => in_array($permission, $permissions, true));
        $actor->forceFill(['id' => 1, 'is_active' => true, 'must_change_password' => false, 'email_verified_at' => '2026-12-01']);
        return $actor;
    }
}
