<?php

namespace Tests\Feature;

use App\Services\Finance\FinancialOperationLock;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PayoutIntegrityLockTest extends TestCase
{
    public function test_mysql_mutex_blocks_second_connection_until_commit(): void
    {
        // Opt in only on a disposable, migrated MySQL test database.
        if (getenv('EASYSAVE_TEST_MYSQL_LOCK') !== '1'
            || DB::getDriverName() !== 'mysql'
            || !str_ends_with(DB::connection()->getDatabaseName(), '_test')) {
            $this->markTestSkipped('Requires opted-in migrated MySQL database ending in _test.');
        }

        $primary = DB::connection();
        self::assertSame(0, $primary->transactionLevel());
        $name = 'payout_mutex_second';
        config(['database.connections.'.$name => $primary->getConfig()]);
        $secondary = DB::connection($name);

        try {
            $secondary->statement('SET SESSION innodb_lock_wait_timeout = 1');
            $primary->beginTransaction();
            app(FinancialOperationLock::class)->acquire(FinancialOperationLock::PAYOUT_INTEGRITY);
            $secondary->beginTransaction();
            try {
                $secondary->table('financial_operation_locks')
                    ->where('name', FinancialOperationLock::PAYOUT_INTEGRITY)->lockForUpdate()->first();
                self::fail('Second connection acquired an already held lock.');
            } catch (QueryException $exception) {
                self::assertSame(1205, (int) ($exception->errorInfo[1] ?? 0));
            }
            $secondary->rollBack();
            $primary->commit();
            $secondary->beginTransaction();
            self::assertNotNull($secondary->table('financial_operation_locks')
                ->where('name', FinancialOperationLock::PAYOUT_INTEGRITY)->lockForUpdate()->first());
        } finally {
            if ($secondary->transactionLevel() > 0) {
                $secondary->rollBack();
            }
            if ($primary->transactionLevel() > 0) {
                $primary->rollBack();
            }
            DB::purge($name);
        }
    }
}
