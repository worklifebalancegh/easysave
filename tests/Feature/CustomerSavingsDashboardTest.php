<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Dashboard\CustomerSavingsDashboardService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CustomerSavingsDashboardTest extends TestCase
{
    private string $originalConnection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalConnection = DB::getDefaultConnection();
        // A separate private in-memory connection; never migrate or modify the configured DB.
        config(['database.connections.dashboard_fixture' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
            'foreign_key_constraints' => true,
        ]]);
        DB::purge('dashboard_fixture');
        DB::setDefaultConnection('dashboard_fixture');

        foreach ([
            'CREATE TABLE savings_challenges (id INTEGER PRIMARY KEY, user_id INTEGER, name TEXT, status TEXT, target_amount DECIMAL(15,2), total_contributed DECIMAL(15,2))',
            'CREATE TABLE savings_schedules (id INTEGER PRIMARY KEY, savings_challenge_id INTEGER, due_date TEXT, period_number INTEGER, expected_amount DECIMAL(15,2), paid_amount DECIMAL(15,2))',
            'CREATE TABLE payments (id INTEGER PRIMARY KEY, user_id INTEGER, savings_challenge_id INTEGER, currency TEXT, status TEXT, amount DECIMAL(15,2))',
            'CREATE TABLE contribution_allocations (id INTEGER PRIMARY KEY, payment_id INTEGER, savings_schedule_id INTEGER, amount DECIMAL(15,2))',
            'CREATE TABLE customer_ledger_entries (id INTEGER PRIMARY KEY, user_id INTEGER, savings_challenge_id INTEGER, side TEXT, amount DECIMAL(15,2))',
            'CREATE TABLE savings_payout_requests (id INTEGER PRIMARY KEY, user_id INTEGER, savings_challenge_id INTEGER, currency TEXT)',
            'CREATE TABLE savings_payout_postings (id INTEGER PRIMARY KEY, savings_payout_request_id INTEGER, posting_type TEXT, currency TEXT, amount DECIMAL(15,2))',
        ] as $sql) {
            DB::statement($sql);
        }
    }

    protected function tearDown(): void
    {
        DB::purge('dashboard_fixture');
        DB::setDefaultConnection($this->originalConnection);
        parent::tearDown();
    }

    public function test_goal_progress_is_verified_capped_per_goal_and_scoped_to_customer(): void
    {
        $this->fixtures();
        $user = (new User)->forceFill(['id' => 1]);
        $service = app(CustomerSavingsDashboardService::class);
        $summary = $service->summary($user);

        $this->assertSame('140.00', $summary['verified_savings']);
        $this->assertSame('200.00', $summary['total_target']);
        $this->assertSame('120.00', $summary['funded_amount']);
        $this->assertSame('80.00', $summary['outstanding_target']);
        $this->assertSame(60.0, $summary['progress_percent']);
        $this->assertSame('10.00', $summary['pending_payments']);
        $this->assertSame(1, $summary['pending_payment_count']);
        $this->assertSame(2, $summary['next_contribution']['challenge_id']);
        $this->assertSame('80.00', $summary['next_contribution']['amount']);
        $this->assertTrue($summary['next_contribution']['pending_verification']);
        $this->assertFalse($summary['next_contribution']['requires_review']);
        $this->assertSame('80.00', $summary['overdue_amount']);
        $this->assertSame(1, $summary['active_challenge_count']);
        $this->assertSame(1, $summary['completed_challenge_count']);
        $this->assertSame('20.00', $service->verifiedContributions($user, 2));
        $this->assertSame('0.00', $service->verifiedContributions($user, 3));
        $this->assertSame([], $service->verifiedByChallenge($user, []));
    }

    public function test_payout_postings_separate_reserved_and_settled_from_savings_balance(): void
    {
        $this->fixtures();
        $user = (new User)->forceFill(['id' => 1]);
        $service = app(CustomerSavingsDashboardService::class);
        $summary = $service->summary($user);
        $this->assertSame('70.00', $summary['savings_balance']);
        $this->assertSame('40.00', $summary['reserved_payouts']);
        $this->assertSame('30.00', $summary['settled_payouts']);

        // A malformed extra settlement on one payout must not be hidden by another reservation.
        DB::statement("INSERT INTO savings_payout_postings VALUES (8, 2, 'settlement', 'GHS', 1)");
        $this->assertNull($service->summary($user)['reserved_payouts']);
    }

    public function test_empty_customer_and_cached_progress_mismatch(): void
    {
        $this->fixtures();
        $service = app(CustomerSavingsDashboardService::class);
        $empty = $service->summary((new User)->forceFill(['id' => 99]));
        $this->assertSame('0.00', $empty['savings_balance']);
        $this->assertSame('0.00', $empty['verified_savings']);
        $this->assertSame('0.00', $empty['reserved_payouts']);
        $this->assertNull($empty['next_contribution']);

        DB::table('savings_challenges')->where('id', 2)->update(['total_contributed' => 25]);
        $summary = $service->summary((new User)->forceFill(['id' => 1]));
        $this->assertTrue($summary['next_contribution']['requires_review']);
        $this->assertSame('120.00', $summary['funded_amount']);
    }

    private function fixtures(): void
    {
        foreach ([
            "INSERT INTO savings_challenges VALUES (1,1,'Finished','completed',100,120),(2,1,'Saving','active',100,20),(3,2,'Other','active',999,999)",
            "INSERT INTO savings_schedules VALUES (1,1,'2000-01-01',1,100,120),(2,2,'2000-01-02',1,100,20),(3,3,'2000-01-01',1,999,0)",
            "INSERT INTO payments VALUES (1,1,1,'GHS','approved',120),(2,1,2,'GHS','approved',20),(3,1,2,'GHS','pending',10),(4,1,2,'GHS','rejected',50),(5,2,3,'GHS','approved',999),(6,1,2,'USD','approved',100),(7,1,3,'GHS','approved',100)",
            "INSERT INTO contribution_allocations VALUES (1,1,1,120),(2,2,2,20),(3,3,2,10),(4,4,2,50),(5,5,3,999),(6,6,2,100),(7,7,3,100),(8,1,2,100)",
            "INSERT INTO customer_ledger_entries VALUES (1,1,1,'credit',120),(2,1,2,'credit',20),(3,1,1,'debit',40),(4,1,1,'debit',30),(5,2,3,'credit',999)",
            "INSERT INTO savings_payout_requests VALUES (1,1,1,'GHS'),(2,1,1,'GHS'),(3,1,1,'GHS'),(4,2,3,'GHS'),(5,1,3,'GHS'),(6,1,1,'USD')",
            "INSERT INTO savings_payout_postings VALUES (1,1,'reservation','GHS',40),(2,2,'reservation','GHS',30),(3,2,'settlement','GHS',30),(4,3,'reservation','GHS',10),(5,3,'reservation_reversal','GHS',10),(6,4,'reservation','GHS',999),(7,5,'reservation','GHS',50),(9,6,'reservation','USD',50)",
        ] as $sql) {
            DB::statement($sql);
        }
    }
}
