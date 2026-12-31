<?php

namespace App\Console\Commands;

use App\Enums\{SavingsPayoutStatus as PS, PayoutDisbursementStatus as DS};
use App\Models\{SavingsPayoutRequest, LedgerTransaction, LedgerAccount, ExternalReconciliationRun, ExternalTransactionMatch, FinancialReconciliationRun};
use App\Services\Development\DevelopmentClock;
use App\Services\Finance\{CustomerLiabilityService, ExternalCashReconciliationService, ExternalStatementEvidenceIntegrityService, LedgerJournalSealService, PayoutReservationJournalIntegrityService, PayoutSettlementJournalIntegrityService, PayoutReversalJournalIntegrityService};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{DB, Route, Storage};
use RuntimeException;
use Throwable;

final class ValidateDevelopmentPayoutCloseout extends Command
{
    protected $signature = 'dev:payout-closeout
        {--baseline-only : Check structural integrity without claiming scenario completion}
        {--settled= : Settled test payout ID}
        {--reversed= : Failed and restored test payout ID}
        {--held= : Processing payout with recorded transfer now held}
        {--internal-run= : Completed daily reconciliation run ID}
        {--external-run= : Reconciled external statement run ID for the settled payout}';

    protected $description = 'Read-only development payout checks and evidence review; never releases funds or closes a period';

    private array $rows = [];

    public function handle(DevelopmentClock $clock): int
    {
        $this->rows=[];
        try {
            $clock->assertSafeEnvironment();
            $this->require(in_array(DB::getDriverName(),['mysql','mariadb'],true),'MySQL/MariaDB required.');
            $this->require(DB::transactionLevel()===0,'Fresh connection transaction required.');
        } catch (Throwable $e) {
            $this->error('Closeout unavailable: use an explicitly allowed local/testing database with development payout testing enabled.');
            return self::FAILURE;
        }

        $baseline=(bool)$this->option('baseline-only');
        $options=['settled','reversed','held','internal-run','external-run'];
        $ids=[];
        foreach ($options as $key) {
            $value=$this->option($key);
            if ($value!==null && (!ctype_digit((string)$value) || (int)$value<1)) {
                $this->error('Invalid positive ID for --'.$key); return self::INVALID;
            }
            if ($value!==null) $ids[$key]=(int)$value;
        }
        if ($baseline && $ids!==[]) {
            $this->error('Use --baseline-only separately from scenario IDs.'); return self::INVALID;
        }
        $complete=!$baseline && count($ids)===count($options);
        if (!$baseline && !$complete && $ids!==[]) {
            $this->error('Supply all five scenario/report IDs, or use --baseline-only.'); return self::INVALID;
        }
        if ($complete && count(array_unique([$ids['settled'],$ids['reversed'],$ids['held']]))!==3) {
            $this->error('Provide three distinct payout IDs.'); return self::INVALID;
        }

        try {
            // Enforced by the DB: even an accidental write in a called service fails.
            DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
            DB::transaction(function() use($complete,$ids) {
                $this->check('Schema / required migrations',fn()=>$this->schema());
                $this->check('Routes / critical permission middleware',fn()=>$this->routes());
                $this->check('All payout status, posting and slot links',fn()=>$this->statusLinks());
                $this->check('All payout journal seals and posting linkage',fn()=>$this->journalLinks());
                $this->check('GL 2001 agrees with customer savings subledger',fn()=>$this->liability());
                $this->check('GL 2003 agrees with open reservations',fn()=>$this->payable());
                if (!$complete) return;

                $this->check('Settled payout #'.$ids['settled'],fn()=>$this->settled($ids['settled']));
                $this->check('Reversed payout #'.$ids['reversed'],fn()=>$this->reversed($ids['reversed']));
                $this->check('Held recorded payout #'.$ids['held'],fn()=>$this->held($ids['held']));
                $this->check('Daily reconciliation run #'.$ids['internal-run'],fn()=>$this->internalRun($ids));
                $this->check('External reconciliation run #'.$ids['external-run'],fn()=>$this->externalRun($ids));
            },1);
        } catch (Throwable $e) {
            $this->rows[]=['Read-only snapshot','FAIL',class_basename($e)];
        }
        $this->table(['Check','Result','Detail'],$this->rows);
        if (collect($this->rows)->contains(fn($row)=>$row[1]==='FAIL')) {
            $this->error('PAYOUT CLOSEOUT: FAIL — investigate; no records repaired.');
            return self::FAILURE;
        }
        if (!$complete) {
            $this->warn('BASELINE CHECKS PASSED — scenario acceptance NOT assessed.');
            return $baseline?self::SUCCESS:self::INVALID;
        }
        $this->info('PAYOUT CLOSEOUT: SCENARIO CHECKS PASSED (development only).');
        $this->warn('Complete the manual negative tests in the closeout matrix; no production release or global financial close is implied.');
        return self::SUCCESS;
    }

    private function schema(): string
    {
        $migrations=[
            '2027_12_27_120004_add_payout_integrity_operation_lock',
            '2027_12_27_120005_enable_payout_reservation',
            '2027_12_27_120006_enable_test_disbursement',
            '2027_12_27_120007_enable_test_settlement',
            '2027_12_27_120008_enable_test_reservation_reversals',
            '2027_12_27_120009_guard_external_payout_matches',
        ];
        $applied=DB::table('migrations')->whereIn('migration',$migrations)->pluck('migration')->all();
        $this->require(!array_diff($migrations,$applied),'One or more required migrations missing.');
        $triggers=DB::table('information_schema.TRIGGERS')->where('TRIGGER_SCHEMA',DB::connection()->getDatabaseName())
            ->pluck('ACTION_STATEMENT','TRIGGER_NAME')->all();
        // Presence checks plus version-specific markers, not a cryptographic DDL attestation.
        $required=[
            'trg_ledger_type_insert'=>'payout_reservation_reversal',
            'trg_journal_seal_validate_insert'=>'payout_reservation_reversal',
            'spp_reservation_validate_insert'=>'reservation_reversal',
            'pd_disbursement_insert'=>'prepared',
            'pd_disbursement_update'=>'Sealed independent no-transfer reversal posting required',
            'spr_before_update'=>'Completed sealed reversal required',
            'spr_before_insert'=>'', 'spr_before_delete'=>'',
            'pd_prelaunch_delete'=>'', 'spp_prelaunch_update'=>'', 'spp_prelaunch_delete'=>'',
            'trg_gl_sealed_insert'=>'', 'trg_customer_gl_sealed_insert'=>'',
            'trg_ledger_entries_no_update'=>'', 'trg_ledger_entries_no_delete'=>'',
            'trg_customer_ledger_no_update'=>'', 'trg_customer_ledger_no_delete'=>'',
            'trg_ledger_transactions_no_update'=>'', 'trg_ledger_transactions_no_delete'=>'',
            'trg_journal_seal_no_update'=>'', 'trg_journal_seal_no_delete'=>'',
            'trg_etm_require_proposal'=>'Invalid or missing matching proposal',
            'trg_etm_validate_financial_source'=>'payout_settlement',
            'trg_ext_match_no_update'=>'','trg_ext_match_no_delete'=>'',
        ];
        foreach($required as $name=>$marker) {
            $this->require(isset($triggers[$name]) && str_contains($triggers[$name],$marker),'Missing or outdated trigger: '.$name);
        }
        $this->require(DB::table('financial_operation_locks')->where('name','payout_integrity')->exists(),'Missing payout operation lock.');
        return count($migrations).' migrations; '.count($required).' trigger markers; operation lock found.';
    }

    private function routes(): string
    {
        $routes=[
            'admin.savings-payouts.reserve'=>'savings-payouts.process',
            'admin.savings-payouts.disbursement.prepare'=>'savings-payouts.process',
            'admin.savings-payouts.disbursement.start'=>'savings-payouts.process',
            'admin.savings-payouts.disbursement.record'=>'savings-payouts.process',
            'admin.savings-payouts.disbursement.hold'=>'savings-payouts.process',
            'admin.savings-payouts.settle'=>'savings-payouts.settle',
            'admin.savings-payouts.reverse-reservation'=>'savings-payouts.settle',
            'admin.finance.external.matches.store'=>'finance.external-matches.create',
            'admin.finance.external.matches.approve'=>'finance.external-matches.verify',
            'admin.finance.external.reconciliation.run'=>'finance.external-reconciliation.run',
        ];
        foreach($routes as $name=>$permission) {
            $route=Route::getRoutes()->getByName($name);
            $this->require($route && in_array('POST',$route->methods(),true),'Missing POST route: '.$name);
            $middleware=$route->gatherMiddleware();
            $this->require(in_array('auth',$middleware,true) && in_array('permission:'.$permission,$middleware,true),'Missing permission/auth on '.$name);
            if (str_starts_with($name,'admin.savings-payouts.')) {
                $this->require(in_array('password.confirm',$middleware,true),'Missing password confirmation on '.$name);
            }
        }
        return count($routes).' protected POST routes found.';
    }

    private function statusLinks(): string
    {
        $count=0;
        foreach(SavingsPayoutRequest::query()->lazyById(100) as $p) {
            $expected=match($p->status) {
                PS::Approved,PS::Processing=>['reservation'],
                PS::Settled=>['reservation','settlement'],
                PS::Failed=>['reservation','reservation_reversal'],
                default=>[],
            };
            $actual=$p->financialPostings()->pluck('posting_type')->map(fn($v)=>$v instanceof \BackedEnum?$v->value:$v)->all();
            sort($expected);sort($actual);
            $this->require($actual===$expected,'Unexpected posting types for payout #'.$p->id);
            $this->require($p->active_slot===($p->status->releasesRequestSlot()?null:1),'Wrong request slot for payout #'.$p->id);
            $instructions=$p->disbursements()->get();
            $this->require(match($p->status) {
                PS::Processing,PS::Settled=>$instructions->count()===1,
                PS::Failed=>$instructions->count()<=1,
                default=>$instructions->isEmpty(),
            },'Unexpected disbursement count for payout #'.$p->id);
            foreach($instructions as $d) {
                $this->require($d->active_slot===($d->status->releasesActiveSlot()?null:1),'Wrong instruction slot for payout #'.$p->id);
            }
            ++$count;
        }
        return $count.' payout records checked.';
    }

    private function journalLinks(): string
    {
        $count=0;
        foreach(LedgerTransaction::query()->where('transaction_type','like','payout%')->lazyById(100) as $journal) {
            try {
                app(LedgerJournalSealService::class)->assertSealValid($journal);
                switch ($journal->transaction_type) {
                    case 'payout_reservation': app(PayoutReservationJournalIntegrityService::class)->assertPosted($journal); break;
                    case 'payout_settlement': app(PayoutSettlementJournalIntegrityService::class)->assertPosted($journal); break;
                    case 'payout_reservation_reversal': app(PayoutReversalJournalIntegrityService::class)->assertPosted($journal); break;
                    default: throw new RuntimeException('Unsupported payout journal type.');
                }
            } catch(Throwable $e) {
                throw new CloseoutCheckFailure('Journal #'.$journal->id.' failed seal or posting validation ('.class_basename($e).').');
            }
            ++$count;
        }
        // Also catches a posting attached to a non-payout journal type.
        $this->require(DB::table('savings_payout_postings')->count()===$count,'Payout journal/posting count mismatch.');
        return $count.' payout journals checked.';
    }

    private function liability(): string
    {
        $gl=$this->glBalance('2001');
        $customer=(string)DB::table('customer_ledger_entries')
            ->selectRaw("COALESCE(SUM(CASE WHEN side='credit' THEN amount ELSE -amount END),0) AS total")->value('total');
        $this->require(bccomp($gl,$customer,2)===0 && bccomp($gl,'0.00',2)>=0,'Customer liability mismatch.');
        return 'GHS '.$gl;
    }

    private function payable(): string
    {
        $gl=$this->glBalance('2003');
        $open=(string)DB::table('savings_payout_requests')->whereIn('status',['approved','processing'])->sum('net_amount');
        $this->require(bccomp($gl,$open,2)===0 && bccomp($gl,'0.00',2)>=0,'Withdrawals payable differs from open requests.');
        return 'GHS '.$gl.' open (including held amounts).';
    }

    private function glBalance(string $code): string
    {
        $account=LedgerAccount::query()->where('code',$code)->where('currency','GHS')->sole();
        $this->require($account->type==='liability','Invalid liability account '.$code);
        return bcadd((string)DB::table('ledger_entries')->where('ledger_account_id',$account->id)
            ->selectRaw("COALESCE(SUM(CASE WHEN side='credit' THEN amount ELSE -amount END),0) AS total")->value('total'),'0.00',2);
    }

    private function settled(int $id): string
    {
        $p=SavingsPayoutRequest::query()->findOrFail($id);
        $d=$p->disbursements()->sole();
        $this->require($p->status===PS::Settled && $d->status===DS::Settled && $p->active_slot===1 && $d->active_slot===1,'Expected terminal settled payout with both slots retained.');
        $r=$p->reservationPosting()->sole();
        $s=$p->settlementPosting()->sole();
        $this->require($s->ledgerTransaction->customerEntries()->count()===0,'Settlement debited customer twice.');
        $this->require(app(CustomerLiabilityService::class)->balance((int)$p->user_id,(int)$p->savings_challenge_id)==='0.00','Settled fixture liability must be zero.');
        $this->evidence($d->evidence_path,$d->evidence_sha256,'payout-evidence/'.$d->reference.'/');
        $this->event($p,'payout.funds_reserved',(int)$r->posted_by);
        $this->event($p,'payout.test_settled',(int)$s->posted_by);
        return 'GHS '.$p->net_amount.'; original reservation and settlement retained; evidence intact.';
    }

    private function reversed(int $id): string
    {
        $p=SavingsPayoutRequest::query()->findOrFail($id);
        $this->require($p->status===PS::Failed && $p->active_slot===null,'Expected failed payout with restored savings.');
        $r=$p->reservationPosting()->sole(); $v=$p->reservationReversalPosting()->sole();
        $this->require(bccomp(app(CustomerLiabilityService::class)->balance((int)$p->user_id,(int)$p->savings_challenge_id),$p->net_amount,2)===0,'Fixture savings not restored (or a new payout was already reserved).');
        $m=$v->ledgerTransaction->metadata;
        $this->evidence($m['proof_path']??null,$m['proof_sha256']??null,'payout-reversal-evidence/'.$p->id.'/');
        $this->event($p,'payout.funds_reserved',(int)$r->posted_by);
        $this->event($p,'payout.reservation_reversed',(int)$v->posted_by);
        return 'GHS '.$p->net_amount.' restored; no cash posting; evidence intact.';
    }

    private function held(int $id): string
    {
        $p=SavingsPayoutRequest::query()->findOrFail($id); $d=$p->disbursements()->sole();
        $this->require($p->status===PS::Processing && $p->active_slot===1 && $d->status===DS::Uncertain && $d->active_slot===1
            && $d->recorded_at && $d->transferred_at && $d->recorded_by && $d->external_reference
            && $d->exception_code==='transfer_outcome_uncertain'
            && !$p->settlementPosting()->exists() && !$p->reservationReversalPosting()->exists(),'Use a previously transfer-recorded instruction now held, with funds and slots still blocked.');
        $this->require(app(CustomerLiabilityService::class)->balance((int)$p->user_id,(int)$p->savings_challenge_id)==='0.00','Held fixture savings should remain reserved.');
        $this->evidence($d->evidence_path,$d->evidence_sha256,'payout-evidence/'.$d->reference.'/');
        $this->event($p,'payout.disbursement_held',(int)$d->prepared_by);
        return 'GHS '.$p->net_amount.' remains reserved; no settlement/reversal; original recorded evidence intact.';
    }

    private function evidence(?string $path,?string $hash,string $prefix): void
    {
        $this->require($path && str_starts_with($path,$prefix) && !str_contains($path,'..') && $hash && preg_match('/^[a-f0-9]{64}$/D',$hash)===1,'Evidence identity invalid.');
        $disk=Storage::disk('local');
        $this->require($disk->exists($path),'Private evidence file unavailable.');
        $stream=$disk->readStream($path);
        $this->require(is_resource($stream),'Private evidence unreadable.');
        try {
            $ctx=hash_init('sha256');hash_update_stream($ctx,$stream);
            $this->require(hash_equals($hash,hash_final($ctx)),'Private evidence hash mismatch.');
        } finally {fclose($stream);}
    }

    private function event(SavingsPayoutRequest $p,string $action,int $actor): void
    {
        $this->require($p->events()->where('event',$action)->where('actor_id',$actor)->count()===1
            && DB::table('financial_audit_events')->where('subject_type','savings_payout_request')->where('subject_id',$p->id)
                ->where('action',$action)->where('actor_id',$actor)->count()===1,'Missing or duplicate event/audit for '.$action);
    }

    private function internalRun(array $ids): string
    {
        $run=FinancialReconciliationRun::query()->findOrFail($ids['internal-run']);
        $this->require($run->status==='completed' && $run->completed_at && $run->cutoff_at
            && (int)$run->failed_checks===0 && (int)$run->not_evaluated_checks===0 && (int)$run->passed_checks>0,'Daily report has failures or is incomplete.');
        $this->require(!FinancialReconciliationRun::query()->whereDate('as_of_date',$run->as_of_date->toDateString())
            ->where('id','>',$run->id)->exists(),'Select latest daily run for that reporting date.');
        $held=SavingsPayoutRequest::query()->findOrFail($ids['held']);
        $this->require($held->events()->where('event','payout.disbursement_held')->where('occurred_at','<=',$run->cutoff_at)->exists(),
            'Daily report cutoff precedes the hold event.');
        $check=function(string $code,string $type,int $id) use($run) {
            $this->require($run->checks()->where('check_code',$code)->where('reference_type',$type)->where('reference_id',$id)->where('result','passed')->exists(),'Daily report lacks passed '.$code.' for #'.$id);
        };
        foreach(['settled','reversed','held'] as $key) {
            $p=SavingsPayoutRequest::query()->findOrFail($ids[$key]);
            foreach($p->financialPostings()->get() as $posting) {
                $this->require($posting->posted_at <= $run->cutoff_at,'Daily report cutoff precedes fixture posting.');
                $code=match($posting->posting_type->value) {
                    'reservation'=>'PAYOUT_RESERVATION_INTEGRITY','settlement'=>'PAYOUT_SETTLEMENT_INTEGRITY','reservation_reversal'=>'PAYOUT_REVERSAL_INTEGRITY',
                };
                $check($code,'ledger_transactions',(int)$posting->ledger_transaction_id);
            }
        }
        $p=SavingsPayoutRequest::query()->findOrFail($ids['settled']);
        $d=$p->disbursements()->sole();
        $check('PAYOUT_SOURCE_OUTFLOW_MISMATCH','external_financial_accounts',(int)$d->source_account_id);
        $check('PAYOUT_PAYABLE_MISMATCH','ledger_accounts',(int)LedgerAccount::query()->where('code','2003')->where('currency','GHS')->sole()->id);
        return 'Completed report with required fixture-specific checks.';
    }

    private function externalRun(array $ids): string
    {
        $run=ExternalReconciliationRun::query()->findOrFail($ids['external-run']);
        $summary=$run->summary??[];
        $this->require($run->status==='reconciled' && $run->completed_at && ($summary['source_close_ready']??false)===true
            && (int)$run->unmatched_transactions===0 && (int)$run->unmatched_gl_entries===0
            && bccomp($run->opening_difference,'0.00',2)===0 && bccomp($run->closing_difference,'0.00',2)===0,'Expected reconciled and source-close-ready statement report.');
        $this->require(!ExternalReconciliationRun::query()->where('external_statement_id',$run->external_statement_id)->where('id','>',$run->id)->exists(),'Select the most recent report for this statement.');
        $p=SavingsPayoutRequest::query()->findOrFail($ids['settled']);
        $d=$p->disbursements()->sole();
        $entry=$p->settlementPosting()->sole()->ledgerTransaction->entries()->where('side','credit')->sole();
        $statement=$run->statement;
        app(ExternalStatementEvidenceIntegrityService::class)->assertValid($statement);
        $this->require((int)$statement->external_financial_account_id===(int)$d->source_account_id,'External report is for a different account.');
        $service=app(ExternalCashReconciliationService::class);
        $count=0; $selected=false;
        foreach($statement->transactions()->lazyById(100) as $tx) {
            $m=ExternalTransactionMatch::query()->where('external_statement_transaction_id',$tx->id)->first();
            $this->require($m && $m->verified_at && $m->verified_at <= $run->completed_at && $service->validMatch($tx,$m),'Current statement match invalid or newer than report.');
            if ((int)$m->ledger_entry_id===(int)$entry->id) $selected=true;
            ++$count;
        }
        $this->require($selected && $count===(int)$run->matched_transactions && $count===(int)$run->total_transactions,'Report does not include the selected settlement match.');
        $periodCount=DB::table('ledger_entries as e')->join('ledger_transactions as j','j.id','=','e.ledger_transaction_id')
            ->where('e.ledger_account_id',$d->source_ledger_account_id)
            ->where('j.posted_at','>=',$statement->period_start_at)->where('j.posted_at','<',$statement->period_end_at)->count();
        $this->require($periodCount===$count,'Source GL period has changed; rerun external reconciliation.');
        $this->require(bccomp($service->ledgerBalance((int)$d->source_ledger_account_id,$statement->period_start_at),$statement->opening_balance,2)===0
            && bccomp($service->ledgerBalance((int)$d->source_ledger_account_id,$statement->period_end_at),$statement->closing_balance,2)===0,
            'Current source GL opening/closing balance differs; rerun external reconciliation.');
        return 'Selected settlement debit included; original statement evidence and current matches valid.';
    }

    private function check(string $name,callable $fn): void
    {
        try { $this->rows[]=[$name,'PASS',$fn()]; }
        catch(Throwable $e) {
            // Only display our explicitly non-sensitive guard messages.
            $this->rows[]=[$name,'FAIL',$e instanceof CloseoutCheckFailure?$e->getMessage():class_basename($e)];
        }
    }

    private function require(bool $valid,string $message): void
    {
        if (!$valid) throw new CloseoutCheckFailure($message);
    }
}

final class CloseoutCheckFailure extends RuntimeException {}
