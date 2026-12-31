<?php

namespace Tests\Feature;

use App\Models\SavingsChallenge;
use App\Models\SavingsProduct;
use App\Services\Admin\SavingsMonitoringService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminSavingsMonitoringTest extends TestCase
{
    private string $originalConnection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalConnection = DB::getDefaultConnection();
        config(['database.connections.savings_monitor_fixture' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]]);
        DB::purge('savings_monitor_fixture');
        DB::setDefaultConnection('savings_monitor_fixture');

        foreach ([
            'CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, email TEXT, phone TEXT)',
            'CREATE TABLE savings_products (id INTEGER PRIMARY KEY, name TEXT, code TEXT, status TEXT, deleted_at TEXT)',
            'CREATE TABLE savings_product_agreements (id INTEGER PRIMARY KEY, savings_product_id INTEGER, version INTEGER, status TEXT)',
            'CREATE TABLE savings_challenges (id INTEGER PRIMARY KEY, user_id INTEGER, savings_product_id INTEGER, name TEXT, challenge_code TEXT, status TEXT, end_date TEXT, target_amount DECIMAL(15,2), total_contributed DECIMAL(15,2))',
            'CREATE TABLE savings_schedules (id INTEGER PRIMARY KEY, savings_challenge_id INTEGER, due_date TEXT, expected_amount DECIMAL(15,2), paid_amount DECIMAL(15,2))',
            'CREATE TABLE savings_challenge_maturities (id INTEGER PRIMARY KEY, savings_challenge_id INTEGER, maturity_date TEXT, recorded_by INTEGER, confirmed_by INTEGER, confirmed_at TEXT)',
            'CREATE TABLE savings_payout_requests (id INTEGER PRIMARY KEY, savings_challenge_id INTEGER, active_slot INTEGER, status TEXT)',
        ] as $sql) {
            DB::statement($sql);
        }

        DB::table('users')->insert(['id' => 1, 'name' => 'Test customer']);
        DB::statement("INSERT INTO savings_products VALUES (1,'Weekly','W','active',NULL),(2,'Monthly','M','active',NULL),(3,'Paused','P','paused',NULL),(4,'Archived','A','active','2026-01-01')");
        DB::statement("INSERT INTO savings_product_agreements VALUES (1,1,1,'published'),(2,2,1,'draft'),(3,3,1,'published'),(4,4,1,'published')");
        // 1-7 completed; 8-11 active. 12 pending, 13 suspended.
        foreach (range(1, 13) as $id) {
            DB::table('savings_challenges')->insert([
                'id' => $id, 'user_id' => 1, 'savings_product_id' => $id === 5 ? 2 : 1,
                'name' => 'Test '.$id, 'challenge_code' => 'ES-'.$id,
                'status' => match (true) {
                    $id <= 7 => 'completed',
                    $id <= 11 => 'active',
                    $id === 12 => 'pending',
                    default => 'suspended',
                },
                'end_date' => '2026-12-20',
                'target_amount' => 100,
                'total_contributed' => $id === 9 ? 20 : 100,
            ]);
            if ($id !== 10) {
                DB::table('savings_schedules')->insert([
                    'id' => $id, 'savings_challenge_id' => $id,
                    'due_date' => '2026-12-20', 'expected_amount' => 100,
                    'paid_amount' => $id === 9 ? 20 : 100,
                ]);
            }
        }
        // 1 valid, 2 maturity today, 3 settled, 4 same-officer,
        // 5 released prior payout, 6 before scheduled end, 7 no confirmation.
        foreach ([1, 2, 3, 4, 5, 6, 7, 8] as $id) {
            DB::table('savings_challenge_maturities')->insert([
                'id' => $id, 'savings_challenge_id' => $id,
                'maturity_date' => match ($id) {
                    2 => '2026-12-31',
                    6 => '2026-12-19',
                    default => '2026-12-21',
                },
                'recorded_by' => 1, 'confirmed_by' => $id === 4 ? 1 : ($id === 7 ? null : 2),
                'confirmed_at' => $id === 7 ? null : '2026-12-22 10:00:00',
            ]);
        }
        DB::statement("INSERT INTO savings_payout_requests VALUES (1,3,1,'settled'),(2,5,NULL,'cancelled')");
    }

    protected function tearDown(): void
    {
        DB::purge('savings_monitor_fixture');
        DB::setDefaultConnection($this->originalConnection);
        parent::tearDown();
    }

    private function ids(string $monitor): array
    {
        return app(SavingsMonitoringService::class)
            ->applyMonitor(SavingsChallenge::query(), $monitor, '2026-12-31')
            ->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function test_passed_maturity_requires_completed_challenge_and_no_blocking_slot(): void
    {
        $this->assertSame([1, 5], $this->ids('matured_no_payout'));
    }

    public function test_maturity_review_includes_missing_invalid_and_unconfirmed_records(): void
    {
        $this->assertSame([4, 6, 7, 9, 10, 11], $this->ids('maturity_review'));
    }

    public function test_completion_and_overdue_filters_preserve_existing_scope_rules(): void
    {
        $this->assertSame([8, 11], $this->ids('fully_funded'));
        $this->assertSame([9], $this->ids('overdue'));
    }

    public function test_product_filter_and_drill_down_use_same_predicate(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-31 12:00:00', 'Africa/Accra'));
        try {
            $monitor = app(SavingsMonitoringService::class);
            $results = $monitor->query(['monitor' => 'matured_no_payout', 'product_id' => 2], true)
                ->get();
            $this->assertSame([5], $results->modelKeys());
            $this->assertTrue($results->first()->maturity->isConfirmed());
            $this->assertSame('Monthly', $results->first()->product->name);
        } finally {
            $this->travelBack();
        }
    }

    public function test_catalogue_readiness_uses_existing_customer_discovery_rule(): void
    {
        $this->assertSame([1], SavingsProduct::availableForEnrollment()->pluck('id')->all());
        $this->assertSame([2], SavingsProduct::query()->where('status', 'active')
            ->whereDoesntHave('publishedAgreement')->pluck('id')->all());
        $products = SavingsProduct::query()->withExists('publishedAgreement')->get()->keyBy('id');
        $this->assertTrue((bool) $products[1]->published_agreement_exists);
        $this->assertFalse((bool) $products[2]->published_agreement_exists);
    }
}
