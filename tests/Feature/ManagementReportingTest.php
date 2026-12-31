<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Admin\ManagementReportCsv;
use App\Services\Admin\OperationalDashboardService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class ManagementReportingTest extends TestCase
{
    private string $originalConnection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalConnection = DB::getDefaultConnection();
        config(['database.connections.management_report_fixture' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]]);
        DB::purge('management_report_fixture');
        DB::setDefaultConnection('management_report_fixture');
        foreach ([
            'CREATE TABLE customer_ledger_entries (id INTEGER PRIMARY KEY, user_id INTEGER, side TEXT, entry_type TEXT, amount DECIMAL(15,2), posted_at TEXT)',
            'CREATE TABLE ledger_accounts (id INTEGER PRIMARY KEY, code TEXT, type TEXT, currency TEXT)',
            'CREATE TABLE ledger_entries (id INTEGER PRIMARY KEY, ledger_account_id INTEGER, side TEXT, amount DECIMAL(15,2))',
            'CREATE TABLE savings_payout_requests (id INTEGER PRIMARY KEY, currency TEXT, status TEXT, net_amount DECIMAL(15,2), requested_at TEXT)',
            'CREATE TABLE savings_payout_postings (id INTEGER PRIMARY KEY, currency TEXT, posting_type TEXT, amount DECIMAL(15,2), posted_at TEXT)',
        ] as $sql) {
            DB::statement($sql);
        }
        DB::statement("INSERT INTO customer_ledger_entries VALUES
            (1,1,'credit','contribution',100,'2026-12-19 23:59:59'),
            (2,1,'credit','contribution',200,'2026-12-20 00:00:00'),
            (3,2,'credit','contribution',50,'2026-12-21 10:00:00'),
            (4,1,'debit','payout_reservation',80,'2026-12-24 10:00:00'),
            (5,2,'credit','contribution',25,'2026-12-28 00:00:00'),
            (6,2,'credit','payout_reservation_reversal',10,'2026-12-24 10:00:00')");
        DB::statement("INSERT INTO ledger_accounts VALUES (1,'2003','liability','GHS'),(2,'2001','liability','GHS')");
        DB::statement("INSERT INTO ledger_entries VALUES (1,1,'credit',80),(2,1,'debit',10),(3,2,'credit',900)");
        DB::statement("INSERT INTO savings_payout_requests VALUES
            (1,'GHS','requested',100,'2026-12-20 10:00:00'),
            (2,'GHS','approved',80,'2026-12-19 10:00:00'),
            (3,'GHS','settled',40,'2026-12-18 10:00:00'),
            (4,'GHS','cancelled',30,'2026-12-27 10:00:00'),
            (5,'USD','requested',999,'2026-12-22 10:00:00')");
        DB::statement("INSERT INTO savings_payout_postings VALUES
            (1,'GHS','settlement',40,'2026-12-27 23:59:59'),
            (2,'GHS','reservation',80,'2026-12-24 10:00:00'),
            (3,'GHS','settlement',20,'2026-12-28 00:00:00'),
            (4,'USD','settlement',999,'2026-12-24 10:00:00')");
    }

    protected function tearDown(): void
    {
        DB::purge('management_report_fixture');
        DB::setDefaultConnection($this->originalConnection);
        parent::tearDown();
    }

    private function actor(array $permissions): User
    {
        $actor = Mockery::mock(User::class)->makePartial();
        $actor->shouldReceive('can')->andReturnUsing(fn ($permission) => in_array($permission, $permissions, true));
        return $actor;
    }

    private function data(array $permissions, string $group = 'week'): array
    {
        return app(OperationalDashboardService::class)->overview(
            $this->actor(array_merge(['admin.dashboard.view'], $permissions)),
            CarbonImmutable::parse('2026-12-20', 'Africa/Accra'),
            CarbonImmutable::parse('2026-12-27', 'Africa/Accra'),
            $group
        );
    }

    public function test_calendar_week_boundaries_and_gross_contribution_scope(): void
    {
        $data = $this->data(['finance.ledger.view']);
        $this->assertSame('250.00', $data['contributions']['gross_amount']);
        $this->assertSame(2, $data['contributions']['posting_count']);
        $this->assertSame(['2026-12-14', '2026-12-21'], array_column($data['contributions']['chart'], 'key'));
        $this->assertSame(['200.00', '50.00'], array_column($data['contributions']['chart'], 'amount'));
        $this->assertCount(8, $this->data(['finance.ledger.view'], 'day')['contributions']['chart']);
        $this->assertSame(['250.00'], array_column($this->data(['finance.ledger.view'], 'month')['contributions']['chart'], 'amount'));
    }

    public function test_liability_components_exclude_other_gl_accounts_and_preserve_payable(): void
    {
        $data = $this->data(['finance.customer-balances.view']);
        $this->assertSame('305.00', $data['liability']);
        $this->assertSame('70.00', $data['liability_breakdown']['withdrawals_payable']);
        $this->assertSame('375.00', $data['liability_breakdown']['combined']);
        DB::table('ledger_accounts')->where('code', '2003')->update(['currency' => 'USD']);
        $data = $this->data(['finance.customer-balances.view']);
        $this->assertNull($data['liability_breakdown']['withdrawals_payable']);
        $this->assertNull($data['liability_breakdown']['combined']);
    }

    public function test_payout_reporting_separates_current_requests_from_period_postings(): void
    {
        $payouts = $this->data(['savings-payouts.view'])['payouts'];
        $this->assertSame(2, $payouts['outstanding_count']);
        $this->assertSame('180.00', $payouts['outstanding_amount']);
        $this->assertSame(2, $payouts['requested_count']);
        $this->assertSame('130.00', $payouts['requested_amount']);
        $this->assertSame(1, $payouts['settled_count']);
        $this->assertSame('40.00', $payouts['settled_amount']);
    }

    public function test_export_omits_unauthorized_sections_and_neutralizes_formula_names(): void
    {
        $data = $this->data(['finance.ledger.view']);
        $this->assertNull($data['payouts']);
        $this->assertNull($data['liability_breakdown']);
        $data['recentCustomers'] = collect([(object) ['name' => 'PRIVATE-NAME']]);
        // Simulate an authorized product aggregate containing a formula prefix.
        $data['products'] = collect([(object) [
            'product_code' => '=1+1', 'product_name' => 'Product',
            'challenge_count' => 1, 'target_amount' => '100.00', 'funded_amount' => '10.00',
        ]]);
        $at = CarbonImmutable::parse('2026-12-31', 'Africa/Accra');
        $rows = iterator_to_array(app(ManagementReportCsv::class)->rows($data, $at, $at, $at), false);
        $sections = array_column($rows, 0);
        $this->assertNotContains('liability', $sections);
        $this->assertNotContains('payouts', $sections);
        $this->assertStringNotContainsString('PRIVATE-NAME', json_encode($rows));
        $product = collect($rows)->first(fn ($row) => $row[0] === 'products_top_10');
        $this->assertStringStartsWith("'=", $product[3]);
    }
}
