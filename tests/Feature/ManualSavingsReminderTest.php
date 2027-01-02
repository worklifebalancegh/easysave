<?php

namespace Tests\Feature;

use App\Services\Communication\ArkeselSmsGateway;
use App\Services\Communication\ManualSavingsReminderService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ManualSavingsReminderTest extends TestCase
{
    public function test_phone_normalization_is_restricted_to_ghanaian_mobile_format(): void
    {
        $this->assertSame('233244000000', ManualSavingsReminderService::phone('024 400 0000'));
        $this->assertSame('233244000000', ManualSavingsReminderService::phone('+233244000000'));
        $this->assertNull(ManualSavingsReminderService::phone('0302000000'));
        $this->assertNull(ManualSavingsReminderService::phone('+441234567890'));
        $this->assertNull(ManualSavingsReminderService::phone('02440000001'));
    }

    public function test_messages_distinguish_due_amount_from_future_target(): void
    {
        $this->assertStringContainsString('GHS 125.50 in scheduled savings contributions is due', ManualSavingsReminderService::message('due', '125.50'));
        $this->assertStringContainsString('GHS 125.50 remains on eligible savings plans', ManualSavingsReminderService::message('remaining', '125.50'));
    }

    public function test_dry_run_gateway_cannot_contact_arkesel(): void
    {
        Http::fake();
        config(['sms_reminders.dry_run' => true, 'sms_reminders.live_enabled' => true,
            'sms_reminders.api_key' => 'test-key', 'sms_reminders.sender' => 'EasySaveGH']);
        $result = app(ArkeselSmsGateway::class)->send('233244000000', 'Test');
        $this->assertSame('failed', $result['status']);
        Http::assertNothingSent();
    }

    public function test_arkesel_acceptance_is_not_delivery_and_reference_is_saved(): void
    {
        $this->liveConfig();
        Http::preventStrayRequests();
        Http::fake(['https://sms.arkesel.com/api/v2/sms/send' => Http::response([
            'status' => 'success', 'data' => [['id' => 'msg-test', 'recipient' => '233244000000']],
        ], 200)]);
        $result = app(ArkeselSmsGateway::class)->send('233244000000', 'Test');
        $this->assertSame('accepted', $result['status']);
        $this->assertSame('msg-test', $result['ref']);
        Http::assertSent(fn (Request $r) => $r->hasHeader('api-key', 'test-key')
            && $r['recipients'] === ['233244000000'] && $r['sender'] === 'EasySaveGH'
            && $r['sandbox'] === false);
        Http::assertSentCount(1);
    }

    public function test_ambiguous_response_is_not_retried(): void
    {
        $this->liveConfig();
        Http::fake(['https://sms.arkesel.com/api/v2/sms/send' => Http::response([], 503)]);
        $result = app(ArkeselSmsGateway::class)->send('233244000000', 'Test');
        $this->assertSame('unknown', $result['status']);
        Http::assertSentCount(1);
    }

    private function liveConfig(): void
    {
        config(['sms_reminders.dry_run' => false, 'sms_reminders.live_enabled' => true,
            'sms_reminders.api_key' => 'test-key', 'sms_reminders.sender' => 'EasySaveGH']);
    }
}
