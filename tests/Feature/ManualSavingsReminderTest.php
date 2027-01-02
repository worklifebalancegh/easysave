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
        $morning = new \DateTimeImmutable('2027-01-02T08:30:00+00:00');
        $afternoon = new \DateTimeImmutable('2027-01-02T14:00:00+00:00');
        $this->assertSame(
            'Good morning, Ama! GHS 125.50 is due on your savings. Please make a deposit. If already paid, thank you! - EasySaveGH',
            ManualSavingsReminderService::message('due', '125.50', 'Ama Mensah', $morning)
        );
        $this->assertSame(
            'Good afternoon, Kwame! GHS 2,450 left to reach your savings goal. Keep saving! - EasySaveGH',
            ManualSavingsReminderService::message('remaining', '2450.00', 'Kwame Asante', $afternoon)
        );
    }

    public function test_greetings_use_ghana_time_and_change_at_correct_boundaries(): void
    {
        foreach ([
            ['2027-01-02T11:59:00+00:00', 'Good morning'],
            ['2027-01-02T12:00:00+00:00', 'Good afternoon'],
            ['2027-01-02T17:59:00+00:00', 'Good afternoon'],
            ['2027-01-02T18:00:00+00:00', 'Good evening'],
            ['2027-01-02T20:00:00+02:00', 'Good evening'],
            ['2027-01-02T14:00:00+03:00', 'Good morning'],
        ] as [$time, $greeting]) {
            $this->assertStringStartsWith($greeting . ', Kofi!',
                ManualSavingsReminderService::message('due', '50.00', 'Kofi Owusu', new \DateTimeImmutable($time)));
        }
    }

    public function test_names_are_optional_and_reminders_remain_short(): void
    {
        $time = new \DateTimeImmutable('2027-01-02T18:00:00+00:00');
        $this->assertStringStartsWith('Good evening, Ama!',
            ManualSavingsReminderService::message('due', '50.00', 'Mrs. Ama Mensah', $time));
        $this->assertStringStartsWith('Good evening!',
            ManualSavingsReminderService::message('due', '50.00', null, $time));
        $this->assertStringStartsWith("Good evening, O'Brien!",
            ManualSavingsReminderService::message('due', '50.00', "O'Brien Mensah", $time));

        $long = ManualSavingsReminderService::message('due', '9999999999999999.99', str_repeat('A', 24), new \DateTimeImmutable('2027-01-02T14:00:00+00:00'));
        $this->assertLessThanOrEqual(160, strlen($long));
        $this->assertMatchesRegularExpression('/^[\x20-\x7E]+$/D', $long);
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
