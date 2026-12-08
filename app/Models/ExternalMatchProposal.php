<?php

namespace App\Models;

use App\Enums\ExternalMatchProposalStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExternalMatchProposal extends Model
{
    //
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'status' => ExternalMatchProposalStatus::class,
            'proposed_amount' => 'decimal:2',
            'proposed_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'evidence_snapshot' => 'array',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(
            ExternalStatementTransaction::class,
            'external_statement_transaction_id'
        );
    }

    public function ledgerEntry(): BelongsTo
    {
        return $this->belongsTo(LedgerEntry::class);
    }

    public function proposer(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'proposed_by'
        );
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'reviewed_by'
        );
    }

    public function finalizedMatch(): BelongsTo
    {
        return $this->belongsTo(
            ExternalTransactionMatch::class,
            'external_transaction_match_id'
        );
    }
    
}
