<?php

namespace App\Console\Commands;

use App\Models\SavingsChallenge;
use App\Models\User;
use App\Services\Finance\FinancialAuditService;
use App\Services\Savings\ManualSavingsCompletionService;
use App\Services\SavingsCompletionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class CompleteMaturedSavings extends Command
{
    protected $signature = 'savings:complete-matured {--dry-run : Assess without writing} {--challenge= : Restrict to one challenge ID}';

    protected $description = 'Complete fully funded savings challenges after their scheduled end date';

    public function handle(
        ManualSavingsCompletionService $readiness,
        SavingsCompletionService $completion,
        FinancialAuditService $audit
    ): int {
        $dryRun = (bool) $this->option('dry-run');
        if (!$dryRun && !config('savings.automatic_completion_enabled', false)) {
            $this->error('Automatic completion is disabled. Use --dry-run to inspect.');
            return self::FAILURE;
        }

        $id = $this->option('challenge');
        if ($id !== null && (!ctype_digit((string) $id) || (int) $id < 1)) {
            $this->error('Provide a positive challenge ID.');
            return self::INVALID;
        }

        $counts = ['examined' => 0, 'eligible' => 0, 'completed' => 0, 'blocked' => 0, 'errors' => 0];
        $query = SavingsChallenge::query()->pastScheduledEnd()
            ->where('target_amount', '>', 0)
            ->whereColumn('total_contributed', 'target_amount');
        if ($id !== null) {
            $query->whereKey($id);
        }

        $query->select(['id', 'user_id'])->chunkById(100, function ($rows) use (
            $dryRun, $readiness, $completion, $audit, &$counts
        ) {
            foreach ($rows as $row) {
                $counts['examined']++;
                try {
                    $result = DB::transaction(function () use ($row, $dryRun, $readiness, $completion, $audit) {
                        $customer = User::query()->lockForUpdate()->findOrFail($row->user_id);
                        $customer->customerProfile()->lockForUpdate()->first();
                        $challenge = SavingsChallenge::query()->lockForUpdate()->findOrFail($row->id);
                        if ((int) $challenge->user_id !== (int) $customer->id) {
                            throw new RuntimeException('Challenge ownership changed.');
                        }
                        $challenge->schedules()->orderBy('period_number')->lockForUpdate()->get();
                        $assessment = $readiness->assess($challenge);
                        if (!$assessment['eligible']) {
                            return ['state' => 'blocked', 'checks' => $assessment['failed_checks']];
                        }
                        if ($dryRun) {
                            return ['state' => 'eligible'];
                        }
                        if (!$completion->completeIfFullyFunded($challenge)) {
                            throw new RuntimeException('Completion service declined eligible challenge.');
                        }
                        $challenge->refresh();
                        $audit->record(null, 'savings.challenge.automatically_completed', 'savings_challenge', $challenge->id, [
                            'customer_id' => $customer->id,
                            'previous_status' => 'active',
                            'new_status' => 'completed',
                            'completion_method' => 'scheduled',
                            'checks' => $assessment['checks'],
                            'target_amount' => $assessment['target_amount'],
                            'recorded_funding' => $assessment['recorded_funding'],
                            'ledger_balance' => $assessment['ledger_balance'],
                            'currency' => $assessment['currency'],
                            'completed_at' => $challenge->completed_at->toIso8601String(),
                        ]);
                        return ['state' => 'completed'];
                    }, 3);
                    $counts[$result['state']]++;
                    $this->line('Challenge '.$row->id.': '.$result['state'].
                        (isset($result['checks']) ? ' ('.implode(', ', $result['checks']).')' : ''));
                } catch (Throwable $exception) {
                    $counts['errors']++;
                    report($exception);
                    $this->error('Challenge '.$row->id.': completion assessment failed; see application logs.');
                }
            }
        });

        $this->line(json_encode($counts, JSON_THROW_ON_ERROR));
        return $counts['errors'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
