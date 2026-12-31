<?php

namespace App\Services\Finance;

use App\Models\{ExternalReconciliationRun,ExternalStatement,ExternalStatementTransaction,ExternalTransactionMatch,User};
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class ExternalCashReconciliationService
{
    public function __construct(
        private readonly ExternalReconciliationFindingService $findings,
        private readonly ExternalMatchCandidateService $candidates,
        private readonly ExternalStatementEvidenceIntegrityService $evidence,
    ) {}

    public function run(ExternalStatement $statement,User $officer): ExternalReconciliationRun
    {
        abort_unless($officer->can('finance.external-reconciliation.run') && $officer->is_active
            && $officer->hasVerifiedEmail() && !$officer->must_change_password && !$officer->hasRole('customer'),403);
        if (DB::transactionLevel()!==0) throw new RuntimeException('External reconciliation requires its own transaction.');
        DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        return DB::transaction(function() use($statement,$officer) {
            app(FinancialOperationLock::class)->acquire(FinancialOperationLock::PAYOUT_INTEGRITY);
            $started=now();
            $statement=ExternalStatement::query()->with('account.ledgerAccount')->findOrFail($statement->id);
            $this->evidence->assertValid($statement);
            $account=$statement->account; $gl=$account->ledgerAccount;
            abort_unless($gl && $gl->type==='asset' && $gl->currency===$statement->currency
                && $account->currency===$statement->currency,422,'Invalid external GL mapping.');
            $opening=$this->ledgerBalance($gl->id,$statement->period_start_at);
            $closing=$this->ledgerBalance($gl->id,$statement->period_end_at);
            $openingDiff=bcsub($statement->opening_balance,$opening,2);
            $closingDiff=bcsub($statement->closing_balance,$closing,2);
            $periodEntries=DB::table('ledger_entries as e')->join('ledger_transactions as j','j.id','=','e.ledger_transaction_id')
                ->where('e.ledger_account_id',$gl->id)->where('j.posted_at','>=',$statement->period_start_at)
                ->where('j.posted_at','<',$statement->period_end_at);
            $periodCount=(clone $periodEntries)->count();
            $validEntries=[]; $issues=[]; $total=0; $debitCount=0; $matchedDebits=0; $matchedDebitAmount='0.00';
            foreach ($statement->transactions()->orderBy('id')->lazyById(200) as $tx) {
                ++$total;
                $isDebit=$tx->direction->value==='debit';
                if ($isDebit) ++$debitCount;
                $match=ExternalTransactionMatch::query()->where('external_statement_transaction_id',$tx->id)->first();
                if ($match && $this->validMatch($tx,$match) && !isset($validEntries[$match->ledger_entry_id])) {
                    $validEntries[$match->ledger_entry_id]=true;
                    if ($isDebit) {
                        ++$matchedDebits; $matchedDebitAmount=bcadd($matchedDebitAmount,$tx->amount,2);
                    }
                    continue;
                }
                $code=$match?'EXTERNAL_MATCH_INVALID_OR_CORRECTED':'EXTERNAL_TRANSACTION_UNMATCHED';
                $description=$match?'Existing match failed revalidation or has an open/approved correction.':'External transaction has no verified eligible GL match.';
                $details=['provider_transaction_id'=>$tx->provider_transaction_id,'direction'=>$tx->direction->value,'match_id'=>$match?->id];
                if ($isDebit && !$match) {
                    $d=DB::table('payout_disbursements')->where('source_account_id',$account->id)
                        ->whereRaw('BINARY external_reference = BINARY ?',[$tx->provider_transaction_id])->first();
                    if ($d && $d->status!=='settled') {
                        $code='PAYOUT_DEBIT_WITHOUT_SETTLEMENT';
                        $description='Statement debit corresponds to a non-settled instruction. Investigate; do not reverse or retry.';
                        $details+=['payout_id'=>$d->savings_payout_request_id,'disbursement_id'=>$d->id,'instruction_status'=>$d->status];
                    }
                }
                $issues[]=[$code,'external_statement_transaction',(int)$tx->id,$description,$tx->amount,'0.00',$details];
            }
            $matched=count($validEntries);
            foreach ((clone $periodEntries)->select('e.id','e.amount','e.side','j.id as journal_id','j.transaction_type','j.event_key')
                ->orderBy('e.id')->cursor() as $entry) {
                if (isset($validEntries[$entry->id])) continue;
                $payout=$entry->transaction_type==='payout_settlement';
                $issues[]=[$payout?'PAYOUT_SETTLEMENT_UNMATCHED':'EXTERNAL_GL_ENTRY_UNMATCHED','ledger_entry',(int)$entry->id,
                    $payout?'Settled payout cash credit has no independently matched statement debit.':'GL entry has no eligible statement match.',
                    (string)$entry->amount,'0.00',['journal_id'=>$entry->journal_id,'event_key'=>$entry->event_key,'side'=>$entry->side]];
            }
            // At the period cutoff, a prepared instruction must have been settled or reversed to be closed.
            $outstanding=DB::table('payout_disbursements')->where('source_account_id',$account->id)
                ->where('prepared_at','<',$statement->period_end_at)
                ->where(function($q) use($statement) {
                    $q->whereIn('status',['prepared','in_progress','transfer_recorded','uncertain'])
                        ->orWhere(fn($q)=>$q->where('status','settled')->where(fn($q)=>$q->whereNull('settled_at')->orWhere('settled_at','>=',$statement->period_end_at)))
                        ->orWhere(fn($q)=>$q->whereIn('status',['cancelled','failed'])->where(fn($q)=>$q->whereNull('verified_at')->orWhere('verified_at','>=',$statement->period_end_at)));
                })->get();
            foreach ($outstanding as $d) {
                $issues[]=['PAYOUT_OUTSTANDING_AT_CUTOFF','payout_disbursement',(int)$d->id,
                    'Instruction was not financially closed before the statement cutoff. Review the original transfer outcome; no automatic status change.',
                    (string)$d->amount,null,['payout_id'=>$d->savings_payout_request_id,'current_status'=>$d->status,'recorded_at'=>$d->recorded_at]];
            }
            $remainingReserved=DB::table('savings_payout_requests as p')
                ->join('savings_payout_postings as rp','rp.savings_payout_request_id','=','p.id')
                ->where('rp.posting_type','reservation')->where('rp.posted_at','<',$statement->period_end_at)
                ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('payout_disbursements as d')->whereColumn('d.savings_payout_request_id','p.id')->where('d.prepared_at','<',$statement->period_end_at))
                ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('savings_payout_postings as sp')->whereColumn('sp.savings_payout_request_id','p.id')->where('sp.posting_type','reservation_reversal')->where('sp.posted_at','<',$statement->period_end_at))
                ->count();
            if (bccomp($openingDiff,'0.00',2)!==0) $issues[]=['EXTERNAL_OPENING_BALANCE_MISMATCH','external_statement',(int)$statement->id,'Provider and GL opening balances differ.',$statement->opening_balance,$opening,[]];
            if (bccomp($closingDiff,'0.00',2)!==0) $issues[]=['EXTERNAL_CLOSING_BALANCE_MISMATCH','external_statement',(int)$statement->id,'Provider and GL closing balances differ.',$statement->closing_balance,$closing,[]];
            $reconciled=bccomp($openingDiff,'0.00',2)===0 && bccomp($closingDiff,'0.00',2)===0
                && $total===(int)$statement->transaction_count && $total===$matched && $periodCount===$matched;
            $run=new ExternalReconciliationRun();
            $run->forceFill([
                'run_reference'=>(string)Str::uuid(),'external_statement_id'=>$statement->id,'initiated_by'=>$officer->id,
                'provider_opening_balance'=>$statement->opening_balance,'provider_closing_balance'=>$statement->closing_balance,
                'gl_opening_balance'=>$opening,'gl_closing_balance'=>$closing,'opening_difference'=>$openingDiff,'closing_difference'=>$closingDiff,
                'total_transactions'=>$total,'matched_transactions'=>$matched,'unmatched_transactions'=>$total-$matched,
                'unmatched_gl_entries'=>max(0,$periodCount-$matched),'status'=>$reconciled?'reconciled':'discrepancy',
                'summary'=>['engine_version'=>'2.0','currency'=>$statement->currency,'ledger_account_id'=>$gl->id,
                    'external_account_id'=>$account->id,'statement_source_hash'=>$statement->source_hash,'period_gl_entries'=>$periodCount,
                    'scope'=>'strict_one_to_one_cash_reconciliation','statement_debits'=>$debitCount,'matched_test_payout_debits'=>$matchedDebits,
                    'matched_test_payout_amount'=>$matchedDebitAmount,'outstanding_source_instructions'=>$outstanding->count(),
                    'unassigned_reservations_all_sources'=>$remainingReserved,
                    'source_close_ready'=>$reconciled && $outstanding->isEmpty(),
                    'simulation_payouts_only'=>true,'global_financial_close'=>false],
                'snapshot_started_at'=>$started,'completed_at'=>now(),'created_at'=>now(),
            ])->save();
            foreach($issues as [$code,$type,$id,$description,$expected,$actual,$details]) {
                $this->findings->record(run:$run,code:$code,severity:'high',subjectType:$type,subjectId:$id,
                    description:$description,expectedAmount:$expected,actualAmount:$actual,evidence:$details);
            }
            return $run;
        },1);
    }

    private function validMatch(ExternalStatementTransaction $tx,ExternalTransactionMatch $m): bool
    {
        if (!$m->verified_at || (int)$m->matched_by===(int)$m->verified_by || bccomp($m->matched_amount,$tx->amount,2)!==0
            || DB::table('external_match_corrections')->where('external_transaction_match_id',$m->id)->whereIn('status',['pending','approved'])->exists()) return false;
        $p=DB::table('external_match_proposals')->where('id',$m->external_match_proposal_id)->first();
        if (!$p || $p->status!=='approved' || (int)$p->external_transaction_match_id!==(int)$m->id
            || (int)$p->external_statement_transaction_id!==(int)$tx->id || (int)$p->ledger_entry_id!==(int)$m->ledger_entry_id
            || (int)$p->proposed_by!==(int)$m->matched_by || (int)$p->reviewed_by!==(int)$m->verified_by
            || !$p->reviewed_at || bccomp((string)$p->proposed_amount,$tx->amount,2)!==0) return false;
        $candidate=$this->candidates->findCandidates($tx,(int)$m->ledger_entry_id,true)->first();
        return $candidate && ($tx->direction->value!=='debit'
            || !in_array((int)$m->verified_by,[(int)$candidate->user_id,(int)$candidate->prepared_by,(int)$candidate->recorded_by,(int)$candidate->verified_by],true));
    }

    private function ledgerBalance(int $ledgerAccountId,CarbonInterface $exclusiveCutoff): string
    {
        $value=DB::table('ledger_entries as e')->join('ledger_transactions as j','j.id','=','e.ledger_transaction_id')
            ->where('e.ledger_account_id',$ledgerAccountId)->where('j.posted_at','<',$exclusiveCutoff)
            ->selectRaw("COALESCE(SUM(CASE WHEN e.side='debit' THEN e.amount WHEN e.side='credit' THEN -e.amount ELSE 0 END),0.00) AS balance")->first();
        return bcadd((string)$value->balance,'0.00',2);
    }
}
