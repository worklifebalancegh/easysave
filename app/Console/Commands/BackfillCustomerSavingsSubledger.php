<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use App\Models\CustomerLedgerEntry;
use App\Models\LedgerAccount;
use App\Models\LedgerEntry;
use App\Models\LedgerTransaction;
use App\Models\Payment;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

#[Signature('app:backfill-customer-savings-subledger')]
#[Description('Command description')]
class BackfillCustomerSavingsSubledger extends Command
{
  protected $signature =
          'finance:backfill-customer-ledger
           {--commit : Persist validated entries}';

      protected $description =
          'Backfill customer savings subledger from existing posted journals';

      public function handle(): int
      {
          $commit = (bool) $this->option('commit');

          $this->info(
              $commit ? 'COMMIT MODE' : 'DRY RUN — no changes'
          );

          $liabilityAccount = LedgerAccount::query()
              ->where('code', '2001')
              ->where('currency', 'GHS')
              ->firstOrFail();

          $created = 0;
          $existing = 0;
          $failed = 0;

          LedgerTransaction::query()
              ->whereNotNull('payment_id')
              ->where('transaction_type', 'contribution')
              ->orderBy('id')
              ->chunkById(100, function ($journals) use (
                  $commit,
                  $liabilityAccount,
                  &$created,
                  &$existing,
                  &$failed
              ) {
                  foreach ($journals as $journal) {
                      try {
                          $result = DB::transaction(function () use (
                              $journal,
                              $commit,
                              $liabilityAccount
                          ) {
                              $journal = LedgerTransaction::query()
                                  ->lockForUpdate()
                                  ->findOrFail($journal->id);

                              $payment = Payment::query()
                                  ->whereKey($journal->payment_id)
                                  ->firstOrFail();

                              if ($payment->status !== 'approved') {
                                  throw new RuntimeException(
                                      'Payment is not approved.'
                                  );
                              }

                              if (!$payment->savings_challenge_id) {
                                  throw new RuntimeException(
                                      'Payment has no savings challenge.'
                                  );
                              }

                              $entries = LedgerEntry::query()
                                  ->where(
                                      'ledger_transaction_id',
                                      $journal->id
                                  )
                                  ->get();

                              $debits = 0;
                              $credits = 0;

                              foreach ($entries as $entry) {
                                  $amount = Money::toPesewas(
                                      (string) $entry->amount
                                  );

                                  if ($entry->side === 'debit') {
                                      $debits += $amount;
                                  } elseif ($entry->side === 'credit') {
                                      $credits += $amount;
                                  } else {
                                      throw new RuntimeException(
                                          'Invalid ledger entry side.'
                                      );
                                  }
                              }

                              if ($debits === 0 || $debits !== $credits) {
                                  throw new RuntimeException(
                                      'Journal is not balanced.'
                                  );
                              }

                              $liabilityEntries = $entries
                                  ->where(
                                      'ledger_account_id',
                                      $liabilityAccount->id
                                  )
                                  ->where('side', 'credit');

                              if ($liabilityEntries->count() !== 1) {
                                  throw new RuntimeException(
                                      'Expected exactly one liability credit.'
                                  );
                              }

                              $liabilityEntry = $liabilityEntries->first();

                              if (Money::toPesewas(
                                  (string) $liabilityEntry->amount
                              ) !== Money::toPesewas(
                                  (string) $payment->amount
                              )) {
                                  throw new RuntimeException(
                                      'Payment and liability credit mismatch.'
                                  );
                              }

                              $existingEntry = CustomerLedgerEntry::query()
                                  ->where(
                                      'ledger_entry_id',
                                      $liabilityEntry->id
                                  )
                                  ->first();

                              if ($existingEntry) {
                                  if (
                                      $existingEntry->user_id
                                          !== $payment->user_id
                                      || $existingEntry->savings_challenge_id
                                          !== $payment->savings_challenge_id
                                      || $existingEntry->side !== 'credit'
                                      || Money::toPesewas(
                                          (string) $existingEntry->amount
                                      ) !== Money::toPesewas(
                                          (string) $payment->amount
                                      )
                                  ) {
                                      throw new RuntimeException(
                                          'Existing attribution conflicts with payment.'
                                      );
                                  }

                                  return 'existing';
                              }

                              if (!$commit) {
                                  return 'would_create';
                              }

                              $subledger = new CustomerLedgerEntry();

                              $subledger->forceFill([
                                  'ledger_transaction_id' => $journal->id,
                                  'ledger_entry_id' => $liabilityEntry->id,
                                  'user_id' => $payment->user_id,
                                  'savings_challenge_id' =>
                                      $payment->savings_challenge_id,
                                  'entry_type' => 'contribution',
                                  'side' => 'credit',
                                  'amount' => $liabilityEntry->amount,
                                  'posted_at' => $journal->posted_at,
                              ])->save();

                              return 'created';
                          });

                          if ($result === 'existing') {
                              $existing++;
                          } else {
                              $created++;
                          }
                      } catch (Throwable $e) {
                          $failed++;

                          $this->error(
                              'Journal ' . $journal->id . ': ' .
                              $e->getMessage()
                          );
                      }
                  }
              });

          $this->table(
              ['Result', 'Count'],
              [
                  [$commit ? 'Created' : 'Would create', $created],
                  ['Already attributed', $existing],
                  ['Exceptions', $failed],
              ]
          );

          return $failed > 0
              ? self::FAILURE
              : self::SUCCESS;
      }
}
