<?php

namespace Tests\Feature;

use App\Http\Controllers\Customer\NotificationController;
use App\Models\User;
use App\Services\Communication\SavingsNotificationService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SavingsNotificationDispatchTest extends TestCase
{
    private string $originalConnection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalConnection = DB::getDefaultConnection();
        config(['database.connections.notification_fixture' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
            'foreign_key_constraints' => true,
        ]]);
        DB::purge('notification_fixture');
        DB::setDefaultConnection('notification_fixture');
        config(['customer_notifications.enabled' => true, 'customer_notifications.lookback_days' => 7]);
        foreach ([
            'CREATE TABLE users (id INTEGER PRIMARY KEY, is_active INTEGER, email_verified_at TEXT, account_status TEXT, must_change_password INTEGER)',
            'CREATE TABLE roles (id INTEGER PRIMARY KEY, name TEXT, guard_name TEXT)',
            'CREATE TABLE model_has_roles (role_id INTEGER, model_type TEXT, model_id INTEGER)',
            'CREATE TABLE customer_profiles (id INTEGER PRIMARY KEY, user_id INTEGER, kyc_status TEXT)',
            'CREATE TABLE communication_preferences (id INTEGER PRIMARY KEY, user_id INTEGER, version INTEGER, preferences TEXT, reminder_frequency TEXT, reminder_time TEXT)',
            'CREATE TABLE communication_consent_events (id INTEGER PRIMARY KEY, user_id INTEGER, preference_version INTEGER, consent_version TEXT, consent_text TEXT, new_settings TEXT, occurred_at TEXT)',
            'CREATE TABLE savings_challenges (id INTEGER PRIMARY KEY, user_id INTEGER, status TEXT, target_amount DECIMAL(15,2), total_contributed DECIMAL(15,2), enrollment_approved_at TEXT, activated_at TEXT, activation_reviewed_at TEXT, completed_at TEXT, fully_funded_at TEXT, end_date TEXT)',
            'CREATE TABLE savings_schedules (id INTEGER PRIMARY KEY, savings_challenge_id INTEGER, expected_amount DECIMAL(15,2), paid_amount DECIMAL(15,2), due_date TEXT)',
            'CREATE TABLE payments (id INTEGER PRIMARY KEY, user_id INTEGER, savings_challenge_id INTEGER, currency TEXT, status TEXT, verified_at TEXT)',
            'CREATE TABLE savings_payout_requests (id INTEGER PRIMARY KEY, user_id INTEGER, savings_challenge_id INTEGER, currency TEXT)',
            'CREATE TABLE savings_payout_events (id INTEGER PRIMARY KEY, savings_payout_request_id INTEGER, event TEXT, occurred_at TEXT)',
            'CREATE TABLE savings_challenge_maturities (id INTEGER PRIMARY KEY, savings_challenge_id INTEGER, savings_challenge_acceptance_id INTEGER, agreement_hash TEXT, recorded_by INTEGER, confirmed_by INTEGER, maturity_date TEXT, confirmed_at TEXT)',
            'CREATE TABLE savings_challenge_acceptances (id INTEGER PRIMARY KEY, savings_challenge_id INTEGER, user_id INTEGER, agreement_hash TEXT)',
            'CREATE TABLE notifications (id TEXT PRIMARY KEY, type TEXT, notifiable_type TEXT, notifiable_id INTEGER, data TEXT, read_at TEXT, created_at TEXT, updated_at TEXT)',
        ] as $sql) {
            DB::statement($sql);
        }

        DB::statement("INSERT INTO users VALUES (1,1,'2026-12-01','approved',0),(2,1,'2026-12-01','approved',0),(3,0,'2026-12-01','approved',0)");
        DB::statement("INSERT INTO roles VALUES (1,'customer','web')");
        foreach ([1, 2, 3] as $userId) {
            DB::table('model_has_roles')->insert(['role_id' => 1, 'model_type' => (new User)->getMorphClass(), 'model_id' => $userId]);
            DB::table('customer_profiles')->insert(['id' => $userId, 'user_id' => $userId, 'kyc_status' => 'verified']);
        }
        DB::statement("INSERT INTO savings_challenges VALUES (1,1,'active',100,20,'2026-12-29 08:00:00',NULL,NULL,NULL,NULL,'2027-01-31'),(2,2,'active',100,0,NULL,NULL,NULL,NULL,NULL,'2027-01-31'),(3,3,'active',100,0,NULL,NULL,NULL,NULL,NULL,'2027-01-31')");
        DB::statement("INSERT INTO savings_schedules VALUES (1,1,100,20,'2026-12-30'),(2,2,100,0,'2026-12-30'),(3,3,100,0,'2026-12-30')");
        DB::statement("INSERT INTO payments VALUES (1,1,1,'GHS','approved','2026-12-30 10:00:00'),(2,2,1,'GHS','approved','2026-12-30 10:00:00'),(3,1,1,'USD','approved','2026-12-30 10:00:00'),(4,3,3,'GHS','approved','2026-12-30 10:00:00'),(5,1,1,'GHS','rejected','2026-12-20 10:00:00')");
        DB::statement("INSERT INTO savings_payout_requests VALUES (1,1,1,'GHS'),(2,2,1,'GHS')");
        DB::statement("INSERT INTO savings_payout_events VALUES (1,1,'payout.test_settled','2026-12-30 12:00:00'),(2,2,'payout.requested','2026-12-30 12:00:00')");
        $this->consent(1, true);
        // Customer 2 has no saved consent. Customer 3 is inactive.
        $this->consent(3, true);
    }

    protected function tearDown(): void
    {
        DB::purge('notification_fixture');
        DB::setDefaultConnection($this->originalConnection);
        parent::tearDown();
    }

    public function test_dry_run_and_retries_do_not_duplicate_or_reset_read_notifications(): void
    {
        $service = app(SavingsNotificationService::class);
        $now = CarbonImmutable::parse('2026-12-31 09:00:00', 'Africa/Accra');
        $start = CarbonImmutable::parse('2026-12-29 00:00:00', 'Africa/Accra');

        $dry = $service->dispatch($now, $start, true);
        $this->assertSame(4, $dry['would_create']);
        $this->assertSame(0, DatabaseNotification::query()->count());

        $result = $service->dispatch($now, $start, false);
        $this->assertSame(4, $result['created']);
        $this->assertSame([1], DatabaseNotification::query()->distinct()->pluck('notifiable_id')->map(fn ($id) => (int) $id)->all());
        $types = DatabaseNotification::query()->get()->map(fn ($n) => $n->data['type'])->sort()->values()->all();
        $this->assertSame(['payment', 'payout', 'reminder', 'savings'], $types);
        $first = DatabaseNotification::query()->first();
        $first->markAsRead();

        $retry = $service->dispatch($now, $start, false);
        $this->assertSame(0, $retry['created']);
        $this->assertSame(4, $retry['existing']);
        $this->assertNotNull($first->fresh()->read_at);
    }

    public function test_reminder_opt_out_time_pending_payment_and_start_cutoff(): void
    {
        $service = app(SavingsNotificationService::class);
        $start = CarbonImmutable::parse('2026-12-29 00:00:00', 'Africa/Accra');
        $early = $service->dispatch(CarbonImmutable::parse('2026-12-31 07:00:00', 'Africa/Accra'), $start, true, 1);
        $this->assertSame(3, $early['would_create']);

        $now = CarbonImmutable::parse('2026-12-31 09:00:00', 'Africa/Accra');
        DB::statement("INSERT INTO payments VALUES (6,1,1,'GHS','pending',NULL)");
        $pending = $service->dispatch($now, $start, true, 1);
        $this->assertSame(3, $pending['would_create']);
        DB::table('payments')->where('id', 6)->delete();

        $this->consent(1, false);
        // Essential updates still appear when optional consent is disabled.
        $optOut = $service->dispatch($now, $start, false, 1);
        $this->assertSame(3, $optOut['created']);
        $this->assertFalse(DatabaseNotification::query()->get()->contains(fn ($n) => $n->data['type'] === 'reminder'));

        $future = $service->dispatch($now, $now->addDay(), true, 1);
        $this->assertSame(0, $future['would_create']);
    }

    public function test_maturity_notice_waits_until_the_day_has_ended(): void
    {
        $this->consent(1, false);
        DB::statement("INSERT INTO savings_challenge_acceptances VALUES (1,1,1,'hash')");
        DB::statement("INSERT INTO savings_challenge_maturities VALUES (1,1,1,'hash',10,11,'2027-01-31','2026-12-30 00:00:00')");
        $service = app(SavingsNotificationService::class);
        $start = CarbonImmutable::parse('2027-01-30 00:00:00', 'Africa/Accra');
        $sameDay = $service->dispatch(CarbonImmutable::parse('2027-01-31 12:00:00', 'Africa/Accra'), $start, true, 1);
        $this->assertSame(0, $sameDay['would_create']);
        $nextDay = $service->dispatch(CarbonImmutable::parse('2027-02-01 09:00:00', 'Africa/Accra'), $start, false, 1);
        $this->assertSame(1, $nextDay['created']);
        $this->assertSame('Contractual maturity day ended', DatabaseNotification::query()->firstOrFail()->data['title']);
    }

    public function test_other_customer_cannot_mark_notification_as_read(): void
    {
        $service = app(SavingsNotificationService::class);
        $service->dispatch(CarbonImmutable::parse('2026-12-31 09:00:00', 'Africa/Accra'),
            CarbonImmutable::parse('2026-12-29 00:00:00', 'Africa/Accra'), false, 1);
        $notification = DatabaseNotification::query()->firstOrFail();
        $request = Request::create('/notifications/read', 'PATCH');
        $request->setUserResolver(fn () => User::query()->findOrFail(2));

        // Direct controller invocation raises ModelNotFoundException (HTTP middleware maps to 404).
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        app(NotificationController::class)->markAsRead($request, $notification->id);
    }

    private function consent(int $userId, bool $enabled): void
    {
        $settings = [
            'preferences' => ['savings_reminders' => ['database' => $enabled], 'savings_progress' => ['database' => false]],
            'reminder_frequency' => 'due', 'reminder_time' => '08:00',
        ];
        DB::table('communication_preferences')->updateOrInsert(['id' => $userId], [
            'user_id' => $userId, 'version' => 1, 'preferences' => json_encode($settings['preferences']),
            'reminder_frequency' => 'due', 'reminder_time' => '08:00',
        ]);
        DB::table('communication_consent_events')->updateOrInsert(['id' => $userId], [
            'user_id' => $userId, 'preference_version' => 1,
            'consent_version' => config('communication.consent_version'),
            'consent_text' => config('communication.consent_text'),
            'new_settings' => json_encode($settings), 'occurred_at' => '2026-12-28 09:00:00',
        ]);
    }
}
