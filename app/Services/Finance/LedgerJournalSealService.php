<?php

namespace App\Services\Finance;

use App\Models\LedgerJournalSeal;
use App\Models\LedgerTransaction;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class LedgerJournalSealService
{
    public function __construct(
        private readonly ContributionPostingIntegrityService $integrity
    ) {}

    public function seal(
        LedgerTransaction $journal,
        int $officerId
    ): LedgerJournalSeal {

        if (DB::transactionLevel() < 1) {

            throw new RuntimeException(
                'Journal sealing requires a transaction.'
            );
        }

        $journal = LedgerTransaction::query()
            ->lockForUpdate()
            ->findOrFail($journal->id);

        if ($journal->seal()->exists()) {

            throw new RuntimeException(
                'Journal is already sealed.'
            );
        }

        // This version only supports contributions.

        $this->integrity->assertValid($journal);

        $snapshot = $this->snapshot($journal);

        $seal = new LedgerJournalSeal();

        $seal->forceFill([
            'ledger_transaction_id' => $journal->id,

            'entry_count' =>
                count($snapshot['entries']),

            'customer_entry_count' =>
                count($snapshot['customer_entries']),

            'total_debits' =>
                $snapshot['total_debits'],

            'total_credits' =>
                $snapshot['total_credits'],

            'integrity_hash' =>
                $this->hash($snapshot),

            'hash_version' => 1,

            'sealed_by' => $officerId,

            'sealed_at' => now(),
        ])->save();

        return $seal;
    }

    public function assertSealValid(
        LedgerTransaction $journal
    ): void {

        $seal = $journal->seal()->first();

        if (!$seal) {

            throw new RuntimeException(
                'Financial journal has no seal.'
            );
        }

        if ((int) $seal->hash_version !== 1) {

            throw new RuntimeException(
                'Unsupported journal seal version.'
            );
        }

        $snapshot = $this->snapshot($journal);

        if (
            !hash_equals(
                $seal->integrity_hash,
                $this->hash($snapshot)
            )

            || (int) $seal->entry_count
                !== count($snapshot['entries'])

            || (int) $seal->customer_entry_count
                !== count($snapshot['customer_entries'])

            || bccomp(
                (string) $seal->total_debits,
                $snapshot['total_debits'],
                2
            ) !== 0

            || bccomp(
                (string) $seal->total_credits,
                $snapshot['total_credits'],
                2
            ) !== 0
        ) {

            throw new RuntimeException(
                'Financial journal seal integrity failure.'
            );
        }
    }

    private function snapshot(
        LedgerTransaction $journal
    ): array {

        $journal->refresh();

        $entries = $journal->entries()
            ->orderBy('id')
            ->get();

        $customerEntries = $journal->customerEntries()
            ->orderBy('id')
            ->get();

        $attribution =
            $journal->contributionAttribution()
                ->firstOrFail();

        $debits = '0.00';

        $credits = '0.00';

        foreach ($entries as $entry) {

            $amount = (string) $entry->amount;

            if (bccomp($amount, '0.00', 2) <= 0) {

                throw new RuntimeException(
                    'Invalid journal entry amount.'
                );
            }

            if ($entry->side === 'debit') {

                $debits = bcadd(
                    $debits,
                    $amount,
                    2
                );

            } elseif ($entry->side === 'credit') {

                $credits = bcadd(
                    $credits,
                    $amount,
                    2
                );

            } else {

                throw new RuntimeException(
                    'Invalid journal entry side.'
                );
            }
        }

        if (
            bccomp($debits, $credits, 2) !== 0
            || bccomp($debits, '0.00', 2) <= 0
        ) {

            throw new RuntimeException(
                'Unbalanced journal cannot be sealed.'
            );
        }

        return [
            'version' => 1,

            'journal' => $journal->getRawOriginal(),

            'entries' => $entries
                ->map(
                    fn ($entry) =>
                        $entry->getRawOriginal()
                )
                ->all(),

            'customer_entries' => $customerEntries
                ->map(
                    fn ($entry) =>
                        $entry->getRawOriginal()
                )
                ->all(),

            'attribution' =>
                $attribution->getRawOriginal(),

            'total_debits' => $debits,

            'total_credits' => $credits,
        ];
    }

    private function hash(array $snapshot): string
    {
        return hash(
            'sha256',
            json_encode(
                $this->canonicalize($snapshot),
                JSON_THROW_ON_ERROR
            )
        );
    }

    private function canonicalize(array $data): array
    {
        if (!array_is_list($data)) {
            ksort($data);
        }

        foreach ($data as $key => $value) {

            if (is_array($value)) {

                $data[$key] =
                    $this->canonicalize($value);

            } elseif ($value !== null) {

                $data[$key] = (string) $value;
            }
        }

        return $data;
    }
}
