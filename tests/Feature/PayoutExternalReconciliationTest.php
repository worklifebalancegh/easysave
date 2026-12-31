<?php

namespace Tests\Feature;

use App\Models\{ExternalStatementTransaction,LedgerEntry,LedgerTransaction,ExternalTransactionMatch,User};
use App\Services\Finance\{ExternalMatchCandidateService,ExternalMatchProposalService,ExternalCashReconciliationService};
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class PayoutExternalReconciliationTest extends TestCase
{
    public function test_independent_debit_match_does_not_post_again(): void
    {
        if (getenv('EASYSAVE_TEST_PAYOUT_MATCH')!=='1') $this->markTestSkipped('Disposable statement fixture required.');
        self::assertTrue(app()->environment('testing'));
        self::assertContains(DB::getDriverName(),['mysql','mariadb']);
        self::assertStringEndsWith('_test',DB::connection()->getDatabaseName());
        $tx=ExternalStatementTransaction::query()->findOrFail((int)getenv('EASYSAVE_TEST_STATEMENT_TX_ID'));
        $entry=LedgerEntry::query()->findOrFail((int)getenv('EASYSAVE_TEST_SETTLEMENT_ENTRY_ID'));
        $proposer=User::query()->findOrFail((int)getenv('EASYSAVE_TEST_MATCH_PROPOSER_ID'));
        $verifier=User::query()->findOrFail((int)getenv('EASYSAVE_TEST_MATCH_VERIFIER_ID'));
        $runner=User::query()->findOrFail((int)getenv('EASYSAVE_TEST_RECONCILIATION_OFFICER_ID'));
        self::assertSame('debit',$tx->direction->value);
        self::assertSame('credit',$entry->side);
        self::assertSame('payout_settlement',$entry->transaction->transaction_type);
        self::assertNull($tx->match);
        $candidates=app(ExternalMatchCandidateService::class);
        self::assertCount(1,$candidates->findCandidates($tx,(int)$entry->id));
        $wrong=clone $tx;
        $wrong->provider_transaction_id.='-WRONG';
        self::assertCount(0,$candidates->findCandidates($wrong,(int)$entry->id));
        $wrong=clone $tx;
        $wrong->amount=bcadd($tx->amount,'0.01',2);
        self::assertCount(0,$candidates->findCandidates($wrong,(int)$entry->id));

        $prior=app(ExternalCashReconciliationService::class)->run($tx->statement,$runner);
        self::assertSame('discrepancy',$prior->status);
        self::assertTrue($prior->findings()->where('exception_code','PAYOUT_SETTLEMENT_UNMATCHED')->where('subject_id',$entry->id)->exists());
        $journalCount=LedgerTransaction::query()->count();
        $seal=$entry->transaction->seal()->firstOrFail()->integrity_hash;
        $proposals=app(ExternalMatchProposalService::class);
        $proposal=$proposals->propose($tx,$entry,$proposer,'Verified synthetic statement debit is linked to a settled test payout.');
        try {
            $proposals->approve($proposal,$proposer,'Attempting prohibited self approval of the match.');
            self::fail('Self-approval succeeded.');
        } catch (HttpExceptionInterface $e) { self::assertSame(403,$e->getStatusCode()); }
        self::assertFalse(ExternalTransactionMatch::query()->where('ledger_entry_id',$entry->id)->exists());
        $payoutVerifier=DB::table('payout_disbursements')->where('id',
            $entry->transaction->metadata['disbursement_id'])->value('verified_by');
        self::assertNotNull($payoutVerifier);
        try {
            DB::table('external_transaction_matches')->insert([
                'external_statement_transaction_id'=>$tx->id,'ledger_entry_id'=>$entry->id,
                'external_match_proposal_id'=>$proposal->id,'matched_amount'=>$tx->amount,
                'matched_by'=>$proposer->id,'verified_by'=>$payoutVerifier,
                'matching_evidence'=>'Prohibited direct insert by original settlement verifier.',
                'matched_at'=>now(),'verified_at'=>now(),
            ]);
            self::fail('Direct non-independent payout match succeeded.');
        } catch (QueryException $e) { self::assertSame('45000',$e->errorInfo[0]); }
        $proposals->approve($proposal,$verifier,'Independent review confirms exact synthetic reference, source and amount.');
        self::assertSame(1,ExternalTransactionMatch::query()->where('ledger_entry_id',$entry->id)->count());
        self::assertCount(0,$candidates->findCandidates($tx,(int)$entry->id));
        self::assertSame($journalCount,LedgerTransaction::query()->count());
        self::assertSame($seal,$entry->transaction->seal()->firstOrFail()->integrity_hash);
        $next=app(ExternalCashReconciliationService::class)->run($tx->statement,$runner);
        self::assertSame($prior->matched_transactions+1,$next->matched_transactions);
        self::assertSame($prior->unmatched_transactions-1,$next->unmatched_transactions);
        self::assertSame($prior->unmatched_gl_entries-1,$next->unmatched_gl_entries);
        self::assertSame($prior->summary['matched_test_payout_debits']+1,$next->summary['matched_test_payout_debits']);
        self::assertFalse($next->findings()->where('exception_code','PAYOUT_SETTLEMENT_UNMATCHED')->where('subject_id',$entry->id)->exists());
        self::assertSame('discrepancy',$prior->fresh()->status); // previous run is immutable
    }
}
