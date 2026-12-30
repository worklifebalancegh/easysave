<?php

namespace Tests\Feature;

use App\Enums\{PayoutDisbursementStatus as DS,SavingsPayoutStatus as PS};
use App\Models\{SavingsPayoutRequest,User,LedgerTransaction};
use App\Services\Finance\{CustomerLiabilityService,LedgerJournalSealService,PayoutReversalJournalIntegrityService,PayoutReservationJournalIntegrityService,FinancialAuditService};
use App\Services\Savings\PayoutReversalService;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

final class PayoutReversalIntegrationTest extends TestCase
{
    public function test_reversal_restores_savings_once_and_releases_slot(): void
    {
        if (getenv('EASYSAVE_TEST_REVERSAL')!=='1') $this->markTestSkipped('Disposable fixture required.');
        self::assertTrue(app()->environment('testing'));
        self::assertContains(DB::getDriverName(),['mysql','mariadb']);
        self::assertStringEndsWith('_test',DB::connection()->getDatabaseName());
        config(['payouts.financial_processing_enabled'=>true,'payouts.settlement_enabled'=>true]);
        $p= SavingsPayoutRequest::query()->findOrFail((int)getenv('EASYSAVE_TEST_PAYOUT_ID'));
        $actor=User::query()->findOrFail((int)getenv('EASYSAVE_TEST_SETTLEMENT_OFFICER_ID'));
        self::assertContains($p->status,[PS::Approved,PS::Processing]);
        $prior=$p->status;
        $d=$p->activeDisbursement()->first();
        if ($d) {
            self::assertContains($d->status,[DS::Prepared,DS::Uncertain]);
            self::assertTrue(PayoutReversalJournalIntegrityService::noRecordedTransfer($d));
        }
        $rj=$p->reservationPosting()->firstOrFail()->ledgerTransaction;
        $oldHash=$rj->seal()->firstOrFail()->integrity_hash;
        $key=PayoutReversalJournalIntegrityService::eventKey((int)$p->id);
        $liability=app(CustomerLiabilityService::class);
        self::assertSame('0.00',$liability->balance($p->user_id,$p->savings_challenge_id));
        try {
            DB::table('savings_payout_requests')->where('id',$p->id)->update(['status'=>'failed','active_slot'=>null,'exception_code'=>'reservation_reversed']);
            self::fail('Direct slot release without reversal succeeded.');
        } catch (QueryException $e) { self::assertSame('45000',$e->errorInfo[0]); }
        $tmp=tempnam(sys_get_temp_dir(),'reversal-');
        try {
            file_put_contents($tmp,"%PDF-1.4\n% Synthetic no-transfer proof ".Str::uuid()."\n%%EOF\n");
            $proof=new UploadedFile($tmp,'proof.pdf','application/pdf',null,true);
            $ref='TEST-NOTRANSFER-'.Str::ulid();
            $notes='Independent synthetic evidence confirms no transfer occurred.';
            $this->mock(FinancialAuditService::class,fn($mock)=>$mock->shouldReceive('record')->once()->andThrow(new RuntimeException('forced reversal audit failure')));
            try {
                app(PayoutReversalService::class)->reverse($actor,$p,$ref,$notes,$proof);
                self::fail('Expected forced rollback.');
            } catch (RuntimeException $e) { self::assertSame('forced reversal audit failure',$e->getMessage()); }
            finally { $this->app->forgetInstance(FinancialAuditService::class); }
            self::assertSame($prior,$p->fresh()->status);
            self::assertSame(1,$p->fresh()->active_slot);
            self::assertSame('0.00',$liability->balance($p->user_id,$p->savings_challenge_id));
            self::assertFalse(LedgerTransaction::query()->where('event_key',$key)->exists());
            $posting=app(PayoutReversalService::class)->reverse($actor,$p,$ref,$notes,$proof);
            $journal=$posting->ledgerTransaction;
            self::assertSame(4,(int)$journal->seal()->firstOrFail()->hash_version);
            self::assertSame((int)$rj->id,(int)$journal->reversal_of_id);
            self::assertSame(2,$journal->entries()->count());
            self::assertSame(1,$journal->customerEntries()->count());
            self::assertSame('credit',$journal->customerEntries()->firstOrFail()->side);
            self::assertSame($p->net_amount,$liability->balance($p->user_id,$p->savings_challenge_id));
            self::assertSame(PS::Failed,$p->fresh()->status);
            self::assertNull($p->fresh()->active_slot);
            if ($d) {
                self::assertSame($d->status===DS::Prepared?DS::Cancelled:DS::Failed,$d->fresh()->status);
                self::assertNull($d->fresh()->active_slot);
            }
            self::assertSame($oldHash,$rj->seal()->firstOrFail()->integrity_hash);
            self::assertSame(2,$p->financialPostings()->count());
            app(LedgerJournalSealService::class)->assertSealValid($journal);
            app(LedgerJournalSealService::class)->assertSealValid($rj);
            app(PayoutReversalJournalIntegrityService::class)->assertPosted($journal);
            app(PayoutReservationJournalIntegrityService::class)->assertPosted($rj);
            try {
                app(PayoutReversalService::class)->reverse($actor,$p,$ref,$notes,$proof);
                self::fail('Duplicate reversal succeeded.');
            } catch (ValidationException $e) { self::assertArrayHasKey('payout',$e->errors()); }
            self::assertSame(1,LedgerTransaction::query()->where('event_key',$key)->count());
        } finally { @unlink($tmp); }
    }
}
