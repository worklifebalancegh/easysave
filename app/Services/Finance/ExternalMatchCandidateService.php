<?php

namespace App\Services\Finance;

use App\Enums\ExternalStatementStatus;
use App\Models\{ExternalStatementTransaction, LedgerTransaction};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ExternalMatchCandidateService
{
    public function findCandidates(ExternalStatementTransaction $transaction, ?int $entryId = null, bool $includeMatched = false): Collection
    {
        $transaction->loadMissing(['statement','account.ledgerAccount']);
        $s=$transaction->statement; $a=$transaction->account;
        if (!$s || !$a || $s->status !== ExternalStatementStatus::Verified
            || !$s->verified_at || !$s->verified_by || (int)$s->verified_by===(int)$s->imported_by || !$a->verified_at || $a->ledgerAccount?->type !== 'asset'
            || $a->ledgerAccount?->currency !== $transaction->currency
            || (int)$s->external_financial_account_id !== (int)$transaction->external_financial_account_id
            || $transaction->currency !== 'GHS' || $s->currency !== $transaction->currency
            || $a->currency !== $transaction->currency || bccomp($transaction->amount,'0.00',2)<=0
            || $transaction->transaction_at < $s->period_start_at || $transaction->transaction_at >= $s->period_end_at) {
            return collect();
        }
        $query=DB::table('ledger_entries as e')->join('ledger_transactions as j','j.id','=','e.ledger_transaction_id')
            ->where('e.ledger_account_id',$a->ledger_account_id)->where('e.amount',$transaction->amount)
            ->where('e.side',$transaction->direction->ledgerSide())
            ->where('j.posted_at','>=',$s->period_start_at)->where('j.posted_at','<',$s->period_end_at)
            ->when($entryId,fn($q)=>$q->where('e.id',$entryId));
        if (!$includeMatched) {
            $query->whereNotExists(fn($q)=>$q->selectRaw('1')->from('external_transaction_matches as m')->whereColumn('m.ledger_entry_id','e.id'))
                ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('external_transaction_matches as m')->where('m.external_statement_transaction_id',$transaction->id));
        }
        if ($transaction->direction->value === 'credit') {
            if (!$a->payment_destination_id) return collect();
            $query->join('payments as p','p.id','=','j.payment_id')
                ->join('payment_reconciliations as r','r.payment_id','=','p.id')
                ->join('wallet_transactions as w','w.id','=','r.wallet_transaction_id')
                ->where('j.transaction_type','contribution')->where('p.status','approved')->where('w.status','consumed')
                ->where('w.provider_transaction_id',$transaction->provider_transaction_id)
                ->where('w.payment_destination_id',$a->payment_destination_id)
                ->whereColumn('p.payment_destination_id','w.payment_destination_id')
                ->where('w.amount',$transaction->amount)->where('p.amount',$transaction->amount)
                ->where('w.currency',$transaction->currency)->where('p.currency',$transaction->currency)
                ->when($transaction->wallet_transaction_id,fn($q)=>$q->where('w.id',$transaction->wallet_transaction_id))
                ->select('p.payment_code','p.id as payment_id','w.id as wallet_transaction_id','w.provider_transaction_id');
        } else {
            // The currently released payout journal is a simulation, never match it in production.
            if (!app()->environment('local','testing')) return collect();
            $query->join('savings_payout_postings as sp','sp.ledger_transaction_id','=','j.id')
                ->join('savings_payout_requests as p','p.id','=','sp.savings_payout_request_id')
                ->join('payout_disbursements as d','d.savings_payout_request_id','=','p.id')
                ->where('j.transaction_type','payout_settlement')->where('sp.posting_type','settlement')
                ->where('p.status','settled')->where('d.status','settled')->where('d.active_slot',1)
                ->where('d.source_account_id',$a->id)->where('d.source_ledger_account_id',$a->ledger_account_id)
                ->where('d.external_reference',$transaction->provider_transaction_id)
                ->where('d.currency',$transaction->currency)->where('d.amount',$transaction->amount)
                ->where('d.transferred_at','>=',$s->period_start_at)->where('d.transferred_at','<',$s->period_end_at)
                ->select('p.reference as payment_code','p.id as payout_id','d.id as disbursement_id',
                    'd.external_reference as provider_transaction_id','d.prepared_by','d.recorded_by','d.verified_by','p.user_id');
        }
        return $query->addSelect('e.id as ledger_entry_id','e.amount','e.side','j.id as journal_id','j.event_key','j.posted_at')
            ->limit(20)->get()->filter(function($c) use($transaction) {
                if ($c->provider_transaction_id !== $transaction->provider_transaction_id) return false;
                try {
                    $journal=LedgerTransaction::query()->findOrFail($c->journal_id);
                    app(LedgerJournalSealService::class)->assertSealValid($journal);
                    if ($transaction->direction->value==='debit') {
                        app(PayoutSettlementJournalIntegrityService::class)->assertPosted($journal);
                    $payout=\App\Models\SavingsPayoutRequest::query()->findOrFail($c->payout_id);
                    $reservation=$payout->reservationPosting()->firstOrFail()->ledgerTransaction;
                    app(LedgerJournalSealService::class)->assertSealValid($reservation);
                    app(PayoutReservationJournalIntegrityService::class)->assertPosted($reservation);
                    }
                    return true;
                } catch (\RuntimeException | \InvalidArgumentException $e) {
                    report($e); return false;
                }
            })->values();
    }

    public function findContributionCandidates(ExternalStatementTransaction $transaction): Collection
    {
        return $transaction->direction->value === 'credit' ? $this->findCandidates($transaction) : collect();
    }
}
