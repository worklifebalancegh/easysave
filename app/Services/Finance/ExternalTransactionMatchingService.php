<?php

namespace App\Services\Finance;

use App\Enums\ExternalMatchProposalStatus;
use App\Models\{ExternalMatchProposal, ExternalStatementTransaction, ExternalTransactionMatch, LedgerEntry, User};
use Illuminate\Support\Facades\DB;

class ExternalTransactionMatchingService
{
    public function match(
        ExternalStatementTransaction $transaction,
        LedgerEntry $ledgerEntry,
        User $matcher,
        User $verifier,
        string $evidence,
        ExternalMatchProposal $proposal
    ): ExternalTransactionMatch {
        abort_unless(DB::transactionLevel()>0,500,'Final match requires the proposal approval transaction.');
        abort_unless($matcher->can('finance.external-matches.create') && $verifier->can('finance.external-matches.verify')
            && $matcher->is_active && $verifier->is_active && $matcher->hasVerifiedEmail() && $verifier->hasVerifiedEmail()
            && !$matcher->must_change_password && !$verifier->must_change_password
            && !$matcher->hasRole('customer') && !$verifier->hasRole('customer')
            && (int)$matcher->id !== (int)$verifier->id,403,'Independent active matching officers required.');
        abort_unless(mb_strlen(trim($evidence))>=20,422,'Matching evidence required.');
        $proposal=ExternalMatchProposal::query()->lockForUpdate()->findOrFail($proposal->id);
        $transaction=ExternalStatementTransaction::query()->lockForUpdate()->findOrFail($transaction->id);
        $ledgerEntry=LedgerEntry::query()->lockForUpdate()->findOrFail($ledgerEntry->id);
        abort_unless($proposal->status===ExternalMatchProposalStatus::Pending
            && (int)$proposal->external_statement_transaction_id===(int)$transaction->id
            && (int)$proposal->ledger_entry_id===(int)$ledgerEntry->id
            && (int)$proposal->proposed_by===(int)$matcher->id
            && bccomp($proposal->proposed_amount,$transaction->amount,2)===0,422,'Invalid pending proposal.');
        app(ExternalStatementEvidenceIntegrityService::class)->assertValid($transaction->statement);
        $candidate=app(ExternalMatchCandidateService::class)->findCandidates($transaction,(int)$ledgerEntry->id)->first();
        abort_unless($candidate,422,'Proposed match is no longer eligible.');
        if ($transaction->direction->value==='debit') {
            abort_if(in_array((int)$verifier->id,[(int)$candidate->user_id,(int)$candidate->prepared_by,
                (int)$candidate->recorded_by,(int)$candidate->verified_by],true),403,'Payout match verifier must be independent of the transfer and settlement.');
        }
        $match=new ExternalTransactionMatch();
        $match->forceFill([
            'external_statement_transaction_id'=>$transaction->id,'ledger_entry_id'=>$ledgerEntry->id,
            'external_match_proposal_id'=>$proposal->id,'matched_amount'=>$transaction->amount,
            'matched_by'=>$matcher->id,'verified_by'=>$verifier->id,'matching_evidence'=>trim($evidence),
            'matched_at'=>now(),'verified_at'=>now(),
        ])->save();
        return $match;
    }

    // Existing contribution entrypoint remains compatible with the required proposal.
    public function matchContribution(ExternalStatementTransaction $transaction, LedgerEntry $ledgerEntry,
        User $matcher, User $verifier, string $evidence, ExternalMatchProposal $proposal): ExternalTransactionMatch
    {
        abort_unless($transaction->direction->value==='credit',422,'Contribution requires a credit.');
        return $this->match($transaction,$ledgerEntry,$matcher,$verifier,$evidence,$proposal);
    }
}
