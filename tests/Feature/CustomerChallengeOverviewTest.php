<?php

namespace Tests\Feature;

use App\Http\Controllers\Customer\SavingsChallengeController;
use App\Models\CustomerProfile;
use App\Models\SavingsChallenge;
use App\Models\SavingsChallengeAcceptance;
use App\Models\SavingsChallengeMaturity;
use App\Models\User;
use App\Services\Dashboard\CustomerChallengeOverviewService;
use App\Services\Dashboard\CustomerSavingsDashboardService;
use App\Services\Finance\CustomerLiabilityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Mockery;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class CustomerChallengeOverviewTest extends TestCase
{
    private string $originalConnection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalConnection = DB::getDefaultConnection();
        config(['database.connections.challenge_overview_fixture' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
            'foreign_key_constraints' => true,
        ]]);
        DB::purge('challenge_overview_fixture');
        DB::setDefaultConnection('challenge_overview_fixture');

        DB::statement('CREATE TABLE savings_schedules (id INTEGER PRIMARY KEY, savings_challenge_id INTEGER, period_number INTEGER, due_date TEXT, expected_amount DECIMAL(15,2), paid_amount DECIMAL(15,2))');
        DB::statement("INSERT INTO savings_schedules VALUES (1,1,1,'2026-01-01',100,100),(2,1,2,'2026-01-02',100,25),(3,1,3,'2026-02-01',100,0),(4,2,1,'2026-01-01',999,0)");
    }

    protected function tearDown(): void
    {
        DB::purge('challenge_overview_fixture');
        DB::setDefaultConnection($this->originalConnection);
        parent::tearDown();
    }

    public function test_schedule_totals_filters_and_status_are_challenge_scoped(): void
    {
        $service = app(CustomerChallengeOverviewService::class);
        $challenge = $this->challenge();
        $summary = $service->scheduleSummary($challenge, '2026-01-15', '125.00');

        $this->assertSame(3, $summary['total']);
        $this->assertSame(1, $summary['paid']);
        $this->assertSame('125.00', $summary['recorded_paid']);
        $this->assertSame('175.00', $summary['remaining']);
        $this->assertSame(1, $summary['overdue_count']);
        $this->assertSame('75.00', $summary['overdue_amount']);
        $this->assertSame(2, (int) $summary['next']->id);
        $this->assertFalse($summary['requires_review']);
        $this->assertSame('Overdue', $service->scheduleStatus($summary['next'], true, '2026-01-15'));
        $this->assertSame('Due today', $service->scheduleStatus($summary['next'], true, '2026-01-02'));
        $this->assertSame('Partially paid', $service->scheduleStatus($summary['next'], true, '2026-01-01'));

        $this->assertSame(1, $service->schedules($challenge, 'paid', '2026-01-15')->total());
        $this->assertSame(2, $service->schedules($challenge, 'outstanding', '2026-01-15')->total());
        $this->assertSame(1, $service->schedules($challenge, 'overdue', '2026-01-15')->total());
        $this->assertSame(3, $service->schedules($challenge, 'all', '2026-01-15')->total());

        $challenge->forceFill(['status' => 'suspended']);
        $this->assertSame(0, $service->schedules($challenge, 'overdue', '2026-01-15')->total());
        $this->assertNull($service->scheduleSummary($challenge, '2026-01-15', '125.00')['next']);
        $this->assertSame('Unpaid', $service->scheduleStatus($summary['next'], false, '2026-01-15'));
    }

    public function test_pending_payment_or_mismatched_schedule_hides_contribution_action(): void
    {
        $service = app(CustomerChallengeOverviewService::class);
        $challenge = $this->challenge();
        $user = $this->readyUser();
        $summary = $service->scheduleSummary($challenge, '2026-01-15', '125.00');

        $this->assertTrue($service->state($challenge, $user, $summary, '125.00', '175.00', 0, false, '2026-01-15')['can_contribute']);
        $this->assertFalse($service->state($challenge, $user, $summary, '125.00', '175.00', 1, false, '2026-01-15')['can_contribute']);

        $mismatch = $service->scheduleSummary($challenge, '2026-01-15', '120.00');
        $this->assertTrue($mismatch['requires_review']);
        $this->assertFalse($service->state($challenge, $user, $mismatch, '120.00', '180.00', 0, false, '2026-01-15')['can_contribute']);
    }

    public function test_completion_maturity_day_and_blocking_slot_control_assessment_link_not_eligibility(): void
    {
        config(['payouts.requests_enabled' => true]);
        $service = app(CustomerChallengeOverviewService::class);
        $challenge = $this->challenge();
        $challenge->forceFill(['status' => 'active', 'total_contributed' => '300.00']);
        DB::table('savings_schedules')->where('savings_challenge_id', 1)->update(['paid_amount' => 100]);

        $challenge->setRelation('acceptance', (new SavingsChallengeAcceptance)->forceFill([
            'id' => 7, 'agreement_hash' => 'test-agreement-hash',
        ]));
        $challenge->setRelation('maturity', (new SavingsChallengeMaturity)->forceFill([
            'savings_challenge_acceptance_id' => 7, 'agreement_hash' => 'test-agreement-hash',
            'recorded_by' => 10, 'confirmed_by' => 11,
            'confirmed_at' => '2026-01-01 10:00:00', 'maturity_date' => '2026-02-01',
        ]));

        $user = $this->readyUser();
        $summary = $service->scheduleSummary($challenge, '2026-02-02', '300.00');
        $this->assertFalse($service->state($challenge, $user, $summary, '300.00', '0.00', 0, false, '2026-02-02')['can_assess']);

        $challenge->forceFill(['status' => 'completed']);
        $this->assertFalse($service->state($challenge, $user, $summary, '300.00', '0.00', 0, false, '2026-02-01')['can_assess']);
        $this->assertTrue($service->state($challenge, $user, $summary, '300.00', '0.00', 0, false, '2026-02-02')['can_assess']);
        $this->assertFalse($service->state($challenge, $user, $summary, '300.00', '0.00', 0, true, '2026-02-02')['can_assess']);

        config(['payouts.requests_enabled' => false]);
        $this->assertFalse($service->state($challenge, $user, $summary, '300.00', '0.00', 0, false, '2026-02-02')['can_assess']);
    }

    public function test_foreign_challenge_detail_fails_before_reading_financial_data(): void
    {
        $request = Request::create('/my-savings/1');
        $request->setUserResolver(fn () => (new User)->forceFill(['id' => 999]));
        $controller = app(SavingsChallengeController::class);

        try {
            $controller->show($request, $this->challenge(), app(CustomerSavingsDashboardService::class),
                app(CustomerLiabilityService::class), app(CustomerChallengeOverviewService::class));
            $this->fail('Foreign customer must not see a challenge.');
        } catch (HttpException $exception) {
            $this->assertSame(404, $exception->getStatusCode());
        }
    }

    private function challenge(): SavingsChallenge
    {
        $challenge = (new SavingsChallenge)->forceFill([
            'id' => 1, 'user_id' => 5, 'status' => 'active',
            'target_amount' => '300.00', 'total_contributed' => '125.00', 'end_date' => '2026-02-01',
        ]);
        $challenge->setRelation('maturity', null);
        $challenge->setRelation('acceptance', null);
        return $challenge;
    }

    private function readyUser(): User
    {
        $user = Mockery::mock(User::class)->makePartial();
        $user->shouldReceive('hasRole')->with('customer')->andReturn(true);
        $user->forceFill([
            'id' => 5, 'email_verified_at' => '2026-01-01',
            'is_active' => true, 'must_change_password' => false, 'account_status' => 'approved',
        ]);
        $user->setRelation('customerProfile', (new CustomerProfile)->forceFill(['kyc_status' => 'verified']));
        return $user;
    }
}
