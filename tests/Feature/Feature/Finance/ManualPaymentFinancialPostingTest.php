<?php

namespace Tests\Feature\Feature\Finance;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;
use App\Models\ContributionAllocation;
use App\Models\CustomerLedgerEntry;
use App\Models\LedgerEntry;
use App\Models\LedgerTransaction;
use App\Models\Payment;
use App\Models\SavingsChallenge;
use App\Models\WalletTransaction;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class ManualPaymentFinancialPostingTest extends TestCase
{
    /**
     * A basic feature test example.
     */

     use RefreshDatabase;

     private function assertApprovedContribution(
         Payment $payment,
         SavingsChallenge $challenge,
         WalletTransaction $wallet,
         int $expectedPesewas
     ): void {
         $payment->refresh();
         $challenge->refresh();
         $wallet->refresh();

         $this->assertSame('approved', $payment->status);
         $this->assertSame('consumed', $wallet->status);

         $journals = LedgerTransaction::query()
             ->where('payment_id', $payment->id)
             ->get();

         $this->assertCount(1, $journals);

         $journal = $journals->first();

         $entries = LedgerEntry::query()
             ->with('account')
             ->where('ledger_transaction_id', $journal->id)
             ->get();

         $this->assertCount(2, $entries);

         $debits = 0;
         $credits = 0;

         foreach ($entries as $entry) {
             $amount = Money::toPesewas(
                 (string) $entry->amount
             );

             if ($entry->side === 'debit') {
                 $debits += $amount;
             } else {
                 $credits += $amount;
             }
         }

         $this->assertSame($expectedPesewas, $debits);
         $this->assertSame($expectedPesewas, $credits);

         $liabilityEntry = $entries->first(
             fn ($entry) =>
                 $entry->account->code === '2001'
                 && $entry->side === 'credit'
         );

         $this->assertNotNull($liabilityEntry);

         $subledger = CustomerLedgerEntry::query()
             ->where('ledger_entry_id', $liabilityEntry->id)
             ->sole();

         $this->assertSame(
             $payment->user_id,
             $subledger->user_id
         );

         $this->assertSame(
             $challenge->id,
             $subledger->savings_challenge_id
         );

         $this->assertSame(
             $expectedPesewas,
             Money::toPesewas((string) $subledger->amount)
         );

         $allocated = 0;

         foreach (
             ContributionAllocation::query()
                 ->where('payment_id', $payment->id)
                 ->cursor() as $allocation
         ) {
             $allocated += Money::toPesewas(
                 (string) $allocation->amount
             );
         }

         $this->assertSame($expectedPesewas, $allocated);

         $this->assertDatabaseHas('payment_receipts', [
             'payment_id' => $payment->id,
             'status' => 'issued',
         ]);

         $this->assertSame(
             1,
             DB::table('payment_receipts')
                 ->where('payment_id', $payment->id)
                 ->count()
         );
     }

}
