<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

use App\Models\ExternalStatement;
use App\Models\User;
use App\Services\Finance\ExternalCashReconciliationService;
use Throwable;

#[Signature('app:reconcile-external-statement')]
#[Description('Command description')]
class ReconcileExternalStatement extends Command
{
    /**
     * Execute the console command.
     */
     protected $signature = 'finance:reconcile-external
         {statement : External statement ID}
         {--officer= : Authorized finance officer ID}';

     protected $description =
         'Reconcile a verified external financial statement against the GL';

     public function handle(
         ExternalCashReconciliationService $service
     ): int {
         $statement = ExternalStatement::query()
             ->find($this->argument('statement'));

         $officer = User::query()
             ->find($this->option('officer'));

         if (!$statement || !$officer) {
             $this->error('Invalid statement or officer.');

             return self::FAILURE;
         }

         if (!$officer->can(
             'finance.external-reconciliation.run'
         )) {
             $this->error('Officer is not authorized.');

             return self::FAILURE;
         }

         try {
             $run = $service->run($statement, $officer);

             $this->info(
                 'Run reference: ' . $run->run_reference
             );

             $this->table(
                 ['Metric', 'Result'],
                 [
                     ['Status', $run->status],
                     ['Source close readiness', ($run->summary['source_close_ready'] ?? false) ? 'READY FOR REVIEW' : 'BLOCKED'],
                     ['Matched test payout debits', $run->summary['matched_test_payout_debits'] ?? 0],
                     ['Outstanding instructions', $run->summary['outstanding_source_instructions'] ?? 0],
                     ['Unassigned reservations (all accounts)', $run->summary['unassigned_reservations_all_sources'] ?? 0],
                     [
                         'Provider closing balance',
                         $run->provider_closing_balance
                     ],
                     [
                         'GL closing balance',
                         $run->gl_closing_balance
                     ],
                     [
                         'Closing difference',
                         $run->closing_difference
                     ],
                     [
                         'Matched transactions',
                         $run->matched_transactions
                     ],
                     [
                         'Unmatched transactions',
                         $run->unmatched_transactions
                     ],
                     [
                         'Unmatched GL entries',
                         $run->unmatched_gl_entries
                     ],
                 ]
             );

             return $run->status === 'reconciled' && ($run->summary['source_close_ready'] ?? false)
                 ? self::SUCCESS
                 : self::FAILURE;

         } catch (Throwable $e) {
             report($e);

             $this->error(
                 'External reconciliation could not be completed.'
             );

             return self::FAILURE;
         }
     }

}
