<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Communication\ManualSavingsReminderService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ManualSavingsReminderEligibilityTest extends TestCase
{
    private string $originalConnection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalConnection = DB::getDefaultConnection();
        config(['database.connections.sms_fixture' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]]);
        DB::purge('sms_fixture');
        DB::setDefaultConnection('sms_fixture');
        foreach ([
            'CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, email TEXT, phone TEXT, is_active INTEGER, email_verified_at TEXT, account_status TEXT)',
            'CREATE TABLE roles (id INTEGER PRIMARY KEY, name TEXT, guard_name TEXT)',
            'CREATE TABLE model_has_roles (role_id INTEGER, model_type TEXT, model_id INTEGER)',
            'CREATE TABLE customer_profiles (id INTEGER PRIMARY KEY, user_id INTEGER, kyc_status TEXT)',
            'CREATE TABLE communication_preferences (id INTEGER PRIMARY KEY, user_id INTEGER, version INTEGER, preferences TEXT)',
            'CREATE TABLE communication_consent_events (id INTEGER PRIMARY KEY, user_id INTEGER, preference_version INTEGER, consent_version TEXT, consent_text TEXT, new_settings TEXT)',
            'CREATE TABLE savings_challenges (id INTEGER PRIMARY KEY, user_id INTEGER, status TEXT, target_amount DECIMAL(15,2), total_contributed DECIMAL(15,2))',
            'CREATE TABLE savings_schedules (id INTEGER PRIMARY KEY, savings_challenge_id INTEGER, expected_amount DECIMAL(15,2), paid_amount DECIMAL(15,2), due_date TEXT)',
            'CREATE TABLE payments (id INTEGER PRIMARY KEY, savings_challenge_id INTEGER, status TEXT)',
            'CREATE TABLE sms_reminder_contacts (id INTEGER PRIMARY KEY, user_id INTEGER, phone_hash TEXT, preference_version INTEGER)',
        ] as $sql) DB::statement($sql);
        DB::statement("INSERT INTO users VALUES (1,'Test Customer','test@example.test','0244000000',1,'2026-12-01','approved')");
        DB::statement("INSERT INTO roles VALUES (1,'customer','web')");
        DB::table('model_has_roles')->insert(['role_id' => 1, 'model_type' => (new User)->getMorphClass(), 'model_id' => 1]);
        DB::statement("INSERT INTO customer_profiles VALUES (1,1,'verified')");
        DB::statement("INSERT INTO savings_challenges VALUES (1,1,'active',300,20),(2,1,'pending_payment',100,0),(3,1,'completed',100,0)");
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-01-02 12:00:00', 'Africa/Accra'));
        DB::statement("INSERT INTO savings_schedules VALUES (1,1,100,20,'2027-01-01'),(2,1,100,0,'2027-02-01'),(3,1,100,0,'2027-03-01'),(4,2,100,0,'2027-01-02'),(5,3,100,0,'2027-01-01')");
        config(['app.key' => 'test-local-key']);
        $preferences = ['savings_reminders' => ['sms' => true]];
        DB::table('communication_preferences')->insert(['id' => 1, 'user_id' => 1, 'version' => 1, 'preferences' => json_encode($preferences)]);
        DB::table('communication_consent_events')->insert(['id' => 1, 'user_id' => 1, 'preference_version' => 1,
            'consent_version' => config('communication.consent_version'), 'consent_text' => config('communication.consent_text'),
            'new_settings' => json_encode(['preferences' => $preferences])]);
        DB::table('sms_reminder_contacts')->insert(['id' => 1, 'user_id' => 1, 'phone_hash' => ManualSavingsReminderService::hashPhone('233244000000'), 'preference_version' => 1]);
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        DB::purge('sms_fixture');
        DB::setDefaultConnection($this->originalConnection);
        parent::tearDown();
    }

    public function test_amounts_are_aggregated_and_pending_payments_excluded(): void
    {
        $service = app(ManualSavingsReminderService::class);
        $user = User::findOrFail(1);
        $due = $service->assessment($user, 'due');
        $this->assertSame('180.00', $due['amount']);
        $this->assertNull($due['reason']);
        $this->assertSame('380.00', $service->assessment($user, 'remaining')['amount']);
        DB::statement("INSERT INTO payments VALUES (1,1,'pending')");
        $this->assertSame('100.00', $service->assessment($user, 'due')['amount']);
    }

    public function test_changed_number_and_revoked_consent_prevent_send(): void
    {
        $service = app(ManualSavingsReminderService::class);
        $user = User::findOrFail(1);
        $user->phone = '0244000001';
        $this->assertSame('Phone confirmation required', $service->assessment($user, 'due')['reason']);
        DB::table('communication_preferences')->where('user_id', 1)->update(['preferences' => json_encode(['savings_reminders' => ['sms' => false]])]);
        $this->assertSame('SMS consent not recorded', $service->assessment($user, 'due')['reason']);
    }
}
