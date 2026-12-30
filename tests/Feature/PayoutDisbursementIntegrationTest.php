<?php

namespace Tests\Feature;

use App\Enums\{PayoutDisbursementStatus as DS, SavingsPayoutStatus as PS};
use App\Models\{SavingsPayoutRequest, User};
use App\Services\Savings\PayoutDisbursementService;
use App\Services\Finance\{LedgerJournalSealService, PayoutReservationJournalIntegrityService};
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class PayoutDisbursementIntegrationTest extends TestCase
{
    public function test_recording_a_simulated_transfer_does_not_post_cash_or_settle(): void
    {
        if (getenv('EASYSAVE_TEST_DISBURSEMENT') !== '1') $this->markTestSkipped('Disposable fixture required.');
        self::assertTrue(app()->environment('testing'));
        self::assertContains(DB::getDriverName(), ['mysql','mariadb']);
        self::assertStringEndsWith('_test', DB::connection()->getDatabaseName());
        config(['payouts.financial_processing_enabled'=>true,'payouts.settlement_enabled'=>false]);
        $payout = SavingsPayoutRequest::query()->findOrFail((int) getenv('EASYSAVE_TEST_PAYOUT_ID'));
        $actor = User::query()->findOrFail((int) getenv('EASYSAVE_TEST_PROCESSOR_ID'));
        $source = (int) getenv('EASYSAVE_TEST_SOURCE_ACCOUNT_ID');
        self::assertSame(PS::Approved,$payout->status);
        self::assertFalse($payout->disbursements()->exists());
        $journal = $payout->reservationPosting()->firstOrFail()->ledgerTransaction;
        $before = DB::table('ledger_transactions')->count();

        try {
            DB::table('savings_payout_requests')->where('id',$payout->id)->update(['status'=>'processing']);
            self::fail('Direct transition without instruction succeeded.');
        } catch (QueryException $e) { self::assertSame('45000',$e->errorInfo[0]); }

        $service = app(PayoutDisbursementService::class);
        $service->prepare($actor,$payout,$source);
        self::assertSame(PS::Processing,$payout->fresh()->status);
        self::assertSame(DS::Prepared,$payout->activeDisbursement()->firstOrFail()->status);
        try {
            $service->prepare($actor,$payout,$source);
            self::fail('Duplicate instruction succeeded.');
        } catch (ValidationException $e) { self::assertArrayHasKey('payout',$e->errors()); }
        $service->start($actor,$payout);
        self::assertSame(DS::InProgress,$payout->activeDisbursement()->firstOrFail()->status);
        $tmp = tempnam(sys_get_temp_dir(),'payout-');
        try {
            // Unique, synthetic PDF-like test content. MIME validated by service.
            file_put_contents($tmp,"%PDF-1.4\n% Synthetic test ".Str::uuid()."\n%%EOF\n");
            $file = new UploadedFile($tmp,'test.pdf','application/pdf',null,true);
            $service->record($actor,$payout,'TEST-'.Str::ulid(),$file);
        } finally { @unlink($tmp); }
        $d = $payout->activeDisbursement()->firstOrFail();
        self::assertSame(DS::TransferRecorded,$d->status);
        self::assertSame(hash('sha256',Storage::disk('local')->get($d->evidence_path)),$d->evidence_sha256);
        try {
            DB::table('payout_disbursements')->where('id',$d->id)->update(['status'=>'settled']);
            self::fail('Direct settlement succeeded.');
        } catch (QueryException $e) { self::assertSame('45000',$e->errorInfo[0]); }
        $service->hold($actor,$payout,'Synthetic uncertain outcome.');
        self::assertSame(DS::Uncertain,$d->fresh()->status);
        self::assertSame(PS::Processing,$payout->fresh()->status);
        self::assertSame(1,$payout->fresh()->active_slot);
        self::assertSame(1,$payout->disbursements()->count());
        self::assertSame(1,$payout->financialPostings()->count());
        self::assertSame($before,DB::table('ledger_transactions')->count());
        app(LedgerJournalSealService::class)->assertSealValid($journal);
        app(PayoutReservationJournalIntegrityService::class)->assertPosted($journal);
    }
}
