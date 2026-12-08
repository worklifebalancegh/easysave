<?php

namespace App\Http\Controllers\Admin\Finance;

use App\Http\Controllers\Controller;
use App\Models\ExternalMatchProposal;
use App\Models\ExternalStatementTransaction;
use App\Models\LedgerEntry;
use App\Services\Finance\ExternalMatchCandidateService;
use App\Services\Finance\ExternalMatchProposalService;
use Illuminate\Http\Request;

class ExternalMatchProposalController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate([
            'status' => [
                'nullable',
                'in:pending,approved,rejected,cancelled',
            ],
        ]);

        $proposals = ExternalMatchProposal::query()
            ->with([
                'transaction.account',
                'proposer',
                'reviewer',
            ])
            ->when(
                $data['status'] ?? null,
                fn ($query, $status) =>
                    $query->where('status', $status)
            )
            ->latest('proposed_at')
            ->paginate(25)
            ->withQueryString();

        return view(
            'admin.finance.external.matches.index',
            compact('proposals')
        );
    }

    public function candidates(
        ExternalStatementTransaction $transaction,
        ExternalMatchCandidateService $service
    ) {
        $transaction->load(['statement', 'account']);

        $candidates = $service
            ->findContributionCandidates($transaction);

        return view(
            'admin.finance.external.matches.candidates',
            compact('transaction', 'candidates')
        );
    }

    public function store(
        Request $request,
        ExternalStatementTransaction $transaction,
        ExternalMatchProposalService $service
    ) {
        $data = $request->validate([
            'ledger_entry_id' => [
                'required',
                'exists:ledger_entries,id',
            ],

            'notes' => [
                'required',
                'string',
                'min:20',
                'max:3000',
            ],
        ]);

        $entry = LedgerEntry::query()
            ->findOrFail($data['ledger_entry_id']);

        $proposal = $service->propose(
            $transaction,
            $entry,
            $request->user(),
            $data['notes']
        );

        return redirect()
            ->route(
                'admin.finance.external.matches.show',
                $proposal
            )
            ->with(
                'success',
                'Match submitted for independent approval.'
            );
    }

    public function show(ExternalMatchProposal $proposal)
    {
        $proposal->load([
            'transaction.account',
            'transaction.statement',
            'ledgerEntry',
            'proposer',
            'reviewer',
            'finalizedMatch',
        ]);

        return view(
            'admin.finance.external.matches.show',
            compact('proposal')
        );
    }

    public function approve(
        Request $request,
        ExternalMatchProposal $proposal,
        ExternalMatchProposalService $service
    ) {
        $data = $request->validate([
            'notes' => [
                'required',
                'string',
                'min:20',
                'max:3000',
            ],
        ]);

        $service->approve(
            $proposal,
            $request->user(),
            $data['notes']
        );

        return back()->with(
            'success',
            'External transaction match approved.'
        );
    }

    public function reject(
        Request $request,
        ExternalMatchProposal $proposal,
        ExternalMatchProposalService $service
    ) {
        $data = $request->validate([
            'notes' => [
                'required',
                'string',
                'min:20',
                'max:3000',
            ],
        ]);

        $service->reject(
            $proposal,
            $request->user(),
            $data['notes']
        );

        return back()->with(
            'success',
            'Matching proposal rejected.'
        );
    }
}
