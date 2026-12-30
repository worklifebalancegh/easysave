<?php

namespace Tests\Feature;

use App\Enums\SavingsPayoutStatus;
use App\Models\{LedgerTransaction, SavingsPayoutRequest, User};
use App\Services\Finance\{CustomerLiabilityService, FinancialAuditService, LedgerJournalSealService, PayoutReservationJournalIntegrityService};
use App\Services\Savings\SavingsPayoutReservationService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class PayoutReservationIntegrationTest extends TestCase
{
    // Opt-in, commits a reservation into a prepared, disposable MySQL/MariaDB fixture.
    // Do not add RefreshDatabase or DatabaseTransactions; the service owns its transaction.
    public function test_reservation_is_atomic_sealed_and_not_repeatable(): void
    {
        if (getenv('EASYSAVE_TEST_RESERVATION') !== '1') {
            $this->markTestSkipped('Explicit disposable reservation fixture required.');
        }

        $this->assertTrue(app()->environment('testing'));
        $this->assertContains(DB::getDriverName(), ['mysql', 'mariadb']);
        $this->assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        config(['payouts.financial_processing_enabled' => true, 'payouts.settlement_enabled' => false]);

        $payout = SavingsPayoutRequest::query()->findOrFail((int) getenv('EASYSAVE_TEST_PAYOUT_ID'));
        $actor = User::query()->findOrFail((int) getenv('EASYSAVE_TEST_PROCESSOR_ID'));
        $this->assertSame(SavingsPayoutStatus::Authorized, $payout->status);
        $this->assertSame(0, DB::transactionLevel());
        $key = PayoutReservationJournalIntegrityService::eventKey((int) $payout->id);
        $liability = app(CustomerLiabilityService::class);
        $before = $liability->balance($payout->user_id, $payout->savings_challenge_id);
        $this->assertSame($payout->net_amount, $before);
        $historical = DB::table('ledger_journal_seals')->where('hash_version', 1)
            ->orderBy('id')->pluck('integrity_hash', 'id')->all();

        try {
            DB::table('savings_payout_requests')->where('id', $payout->id)->update(['status' => 'approved']);
            $this->fail('Database permitted approval without a reservation.');
        } catch (QueryException $exception) {
            $this->assertSame('45000', $exception->errorInfo[0]);
        }

        $this->mock(FinancialAuditService::class, function ($mock) {
            $mock->shouldReceive('record')->once()->andThrow(new RuntimeException('forced reservation audit failure'));
        });
        try {
            app(SavingsPayoutReservationService::class)->reserve($actor, $payout);
            $this->fail('Expected forced audit failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('forced reservation audit failure', $exception->getMessage());
        } finally {
            $this->app->forgetInstance(FinancialAuditService::class);
        }
        $this->assertSame(SavingsPayoutStatus::Authorized, $payout->fresh()->status);
        $this->assertFalse(LedgerTransaction::query()->where('event_key', $key)->exists());
        $this->assertFalse($payout->financialPostings()->exists());
        $this->assertSame($before, $liability->balance($payout->user_id, $payout->savings_challenge_id));

        $posting = app(SavingsPayoutReservationService::class)->reserve($actor, $payout);
        $journal = $posting->ledgerTransaction;
        $this->assertSame($key, $journal->event_key);
        $this->assertNull($journal->payment_id);
        $this->assertSame(2, (int) $journal->seal->hash_version);
        app(LedgerJournalSealService::class)->assertSealValid($journal);
        app(PayoutReservationJournalIntegrityService::class)->assertPosted($journal);
        $this->assertSame('0.00', $liability->balance($payout->user_id, $payout->savings_challenge_id));
        $this->assertSame(SavingsPayoutStatus::Approved, $payout->fresh()->status);
        $this->assertSame(1, $payout->fresh()->active_slot);
        $this->assertFalse($payout->disbursements()->exists());
        $this->assertSame($historical, DB::table('ledger_journal_seals')->where('hash_version', 1)
            ->orderBy('id')->pluck('integrity_hash', 'id')->all());

        try {
            app(SavingsPayoutReservationService::class)->reserve($actor, $payout);
            $this->fail('Duplicate reservation was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('payout', $exception->errors());
        }
        $this->assertSame(1, LedgerTransaction::query()->where('event_key', $key)->count());
        $this->assertSame(1, $payout->financialPostings()->count());
        $this->assertSame(1, $payout->events()->where('event', 'payout.funds_reserved')->count());
        $this->assertDatabaseHas('financial_audit_events', [
            'subject_id' => $payout->id, 'action' => 'payout.funds_reserved',
        ]);
    }
}
