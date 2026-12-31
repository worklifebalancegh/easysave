<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PayoutCloseoutCommandTest extends TestCase
{
    public function test_closeout_is_disabled_without_development_opt_in(): void
    {
        config(['development.payout_testing_enabled'=>false]);
        $this->artisan('dev:payout-closeout',['--baseline-only'=>true])
            ->expectsOutputToContain('Closeout unavailable')->assertExitCode(1);
    }

    public function test_completed_fixture_scenario_is_read_only(): void
    {
        if (getenv('EASYSAVE_TEST_CLOSEOUT')!=='1') $this->markTestSkipped('Explicit disposable fixture required.');
        self::assertTrue(app()->environment('testing'));
        self::assertContains(DB::getDriverName(),['mysql','mariadb']);
        $database=DB::connection()->getDatabaseName();
        self::assertStringEndsWith('_test',$database);
        config(['development.payout_testing_enabled'=>true,'development.allowed_databases'=>[$database]]);
        $tables=['savings_payout_requests','payout_disbursements','savings_payout_postings','ledger_transactions','ledger_entries',
            'customer_ledger_entries','ledger_journal_seals','financial_audit_events','savings_payout_events',
            'financial_reconciliation_runs','external_reconciliation_runs','external_transaction_matches'];
        $before=[];
        foreach ($tables as $table) $before[$table]=DB::table($table)->count();
        $args=[
            '--settled'=>(int)getenv('EASYSAVE_TEST_SETTLED_PAYOUT_ID'),
            '--reversed'=>(int)getenv('EASYSAVE_TEST_REVERSED_PAYOUT_ID'),
            '--held'=>(int)getenv('EASYSAVE_TEST_HELD_PAYOUT_ID'),
            '--internal-run'=>(int)getenv('EASYSAVE_TEST_INTERNAL_RUN_ID'),
            '--external-run'=>(int)getenv('EASYSAVE_TEST_EXTERNAL_RUN_ID'),
        ];
        $this->artisan('dev:payout-closeout',$args)
            ->expectsOutputToContain('PAYOUT CLOSEOUT: SCENARIO CHECKS PASSED')->assertSuccessful();
        foreach ($tables as $table) self::assertSame($before[$table],DB::table($table)->count(),$table);
        self::assertSame(0,DB::transactionLevel());
    }
}
