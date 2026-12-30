<?php

namespace Tests\Feature;

use App\Enums\{PayoutDisbursementStatus as DS, SavingsPayoutStatus as PS};
use App\Models\{SavingsPayoutRequest, User, LedgerTransaction};
use App\Services\Savings\PayoutSettlementService;
use App\Services\Finance\{FinancialAuditService, LedgerJournalSealService, PayoutReservationJournalIntegrityService, PayoutSettlementJournalIntegrityService};
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

final class PayoutSettlementIntegrationTest extends TestCase
{
    public function test_simulated_settlement_posts_once_without_second_customer_debit(): void
    {
        if (getenv('EASYSAVE_TEST_SETTLEMENT') !== '1') $this->markTestSkipped('Disposable fixture required.');
        self::assertTrue(app()->environment('testing'));
        self::assertContains(DB::getDriverName(),['mysql','mariadb']);
        self::assertStringEndsWith('_test',DB::connection()->getDatabaseName());
        config(['payouts.financial_processing_enabled'=>true,'payouts.settlement_enabled'=>true]);
        $payout = SavingsPayoutRequest::query()->findOrFail((int)getenv('EASYSAVE_TEST_PAYOUT_ID'));
        $actor = User::query()->findOrFail((int)getenv('EASYSAVE_TEST_SETTLEMENT_OFFICER_ID'));
        $d = $payout->activeDisbursement()->firstOrFail();
        self::assertSame(PS::Processing,$payout->status);
        self::assertSame(DS::TransferRecorded,$d->status);
        self::assertFalse($payout->settlementPosting()->exists());
        $rj = $payout->reservationPosting()->firstOrFail()->ledgerTransaction;
        $before = DB::table('customer_ledger_entries')->count();
        $oldHash = $rj->seal()->firstOrFail()->integrity_hash;
        $key = PayoutSettlementJournalIntegrityService::eventKey((int)$payout->id);

        try {
            DB::table('savings_payout_requests')->where('id',$payout->id)->update(['status'=>'settled','settled_at'=>now()]);
            self::fail('Direct settlement bypass succeeded.');
        } catch (QueryException $e) { self::assertSame('45000',$e->errorInfo[0]); }
        try {
            app(PayoutSettlementService::class)->settle($actor,$payout,$d->external_reference,'0.00','Synthetic evidence independently reviewed.');
            self::fail('Wrong amount accepted.');
        } catch (ValidationException $e) { self::assertArrayHasKey('payout',$e->errors()); }

        $this->mock(FinancialAuditService::class,fn($mock)=>$mock->shouldReceive('record')->once()->andThrow(new RuntimeException('forced settlement audit failure')));
        try {
            app(PayoutSettlementService::class)->settle($actor,$payout,$d->external_reference,$d->amount,'Synthetic evidence independently reviewed.');
            self::fail('Expected forced failure.');
        } catch (RuntimeException $e) { self::assertSame('forced settlement audit failure',$e->getMessage()); }
        finally { $this->app->forgetInstance(FinancialAuditService::class); }

        self::assertSame(PS::Processing,$payout->fresh()->status);
        self::assertSame(DS::TransferRecorded,$d->fresh()->status);
        self::assertFalse($payout->settlementPosting()->exists());
        self::assertFalse(LedgerTransaction::query()->where('event_key',$key)->exists());

        $posting = app(PayoutSettlementService::class)->settle($actor,$payout,$d->external_reference,$d->amount,'Synthetic evidence independently reviewed.');
        $journal = $posting->ledgerTransaction;
        self::assertSame($key,$journal->event_key);
        self::assertSame(3,(int)$journal->seal()->firstOrFail()->hash_version);
        self::assertSame(2,$journal->entries()->count());
        self::assertSame(0,$journal->customerEntries()->count());
        self::assertSame($before,DB::table('customer_ledger_entries')->count());
        self::assertSame($oldHash,$rj->seal()->firstOrFail()->integrity_hash);
        self::assertSame(PS::Settled,$payout->fresh()->status);
        self::assertSame(DS::Settled,$d->fresh()->status);
        self::assertSame(1,$payout->fresh()->active_slot);
        self::assertSame(2,$payout->financialPostings()->count());
        app(LedgerJournalSealService::class)->assertSealValid($rj);
        app(LedgerJournalSealService::class)->assertSealValid($journal);
        app(PayoutReservationJournalIntegrityService::class)->assertPosted($rj);
        app(PayoutSettlementJournalIntegrityService::class)->assertPosted($journal);
        try {
            app(PayoutSettlementService::class)->settle($actor,$payout,$d->external_reference,$d->amount,'Synthetic evidence independently reviewed.');
            self::fail('Duplicate settlement allowed.');
        } catch (ValidationException $e) { self::assertArrayHasKey('payout',$e->errors()); }
        self::assertSame(1,LedgerTransaction::query()->where('event_key',$key)->count());
    }
}
