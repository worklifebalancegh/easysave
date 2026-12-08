<?php

namespace Tests\Feature\Feature\Finance;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use App\Models\CustomerLedgerEntry;
use App\Models\LedgerEntry;
use App\Models\LedgerTransaction;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FinancialLedgerImmutabilityTest extends TestCase
{
  use RefreshDatabase;

   /**
    * Replace this helper with the project's actual
    * approved-payment posting factory or fixture.
    *
    * It must create a complete posted journal,
    * GL entries and customer subledger attribution.
    */
   private function postedRecords(): array
   {
       throw new \LogicException(
           'Connect this helper to the EasySaveGH finance test fixtures.'
       );
   }

   public function test_general_ledger_entry_cannot_be_updated(): void
   {
       [$journal, $entry, $subledger] = $this->postedRecords();

       $this->expectException(QueryException::class);

       DB::table('ledger_entries')
           ->where('id', $entry->id)
           ->update(['amount' => '999.00']);
   }

   public function test_general_ledger_entry_cannot_be_deleted(): void
   {
       [$journal, $entry, $subledger] = $this->postedRecords();

       $this->expectException(QueryException::class);

       DB::table('ledger_entries')
           ->where('id', $entry->id)
           ->delete();
   }

   public function test_customer_subledger_cannot_be_updated(): void
   {
       [$journal, $entry, $subledger] = $this->postedRecords();

       $this->expectException(QueryException::class);

       DB::table('customer_ledger_entries')
           ->where('id', $subledger->id)
           ->update(['amount' => '999.00']);
   }

   public function test_customer_subledger_cannot_be_deleted(): void
   {
       [$journal, $entry, $subledger] = $this->postedRecords();

       $this->expectException(QueryException::class);

       DB::table('customer_ledger_entries')
           ->where('id', $subledger->id)
           ->delete();
   }

   public function test_posted_journal_cannot_be_updated(): void
   {
       [$journal, $entry, $subledger] = $this->postedRecords();

       $this->expectException(QueryException::class);

       DB::table('ledger_transactions')
           ->where('id', $journal->id)
           ->update(['description' => 'Tampered journal']);
   }

   public function test_posted_journal_cannot_be_deleted(): void
   {
       [$journal, $entry, $subledger] = $this->postedRecords();

       $this->expectException(QueryException::class);

       DB::table('ledger_transactions')
           ->where('id', $journal->id)
           ->delete();
   }

}
