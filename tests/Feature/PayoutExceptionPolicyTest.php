<?php

namespace Tests\Feature;

use App\Services\Savings\PayoutExceptionPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PayoutExceptionPolicyTest extends TestCase
{
    private ?string $originalConnection = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalConnection = DB::getDefaultConnection();
        config(['database.connections.payout_scope_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]]);
        DB::setDefaultConnection('payout_scope_test');
        DB::statement('CREATE TABLE savings_challenges (id INTEGER PRIMARY KEY, user_id INTEGER)');
        DB::statement('CREATE TABLE payments (id INTEGER PRIMARY KEY, user_id INTEGER, savings_challenge_id INTEGER)');
        DB::statement('CREATE TABLE financial_reconciliation_exceptions (id INTEGER PRIMARY KEY, reference_type TEXT, reference_id INTEGER, exception_code TEXT, status TEXT)');
        DB::table('savings_challenges')->insert([['id'=>1,'user_id'=>11],['id'=>2,'user_id'=>22]]);
        DB::table('payments')->insert([['id'=>1,'user_id'=>11,'savings_challenge_id'=>1],['id'=>2,'user_id'=>22,'savings_challenge_id'=>2]]);
    }

    protected function tearDown(): void
    {
        if ($this->originalConnection !== null) {
            DB::setDefaultConnection($this->originalConnection);
        }
        DB::purge('payout_scope_test');
        parent::tearDown();
    }

    private function exception(string $type, int $id, string $code, string $status = 'open'): void
    {
        DB::table('financial_reconciliation_exceptions')->insert([
            'reference_type'=>$type,'reference_id'=>$id,'exception_code'=>$code,'status'=>$status,
        ]);
    }

    private function assess(): void
    {
        DB::transaction(fn () => (new PayoutExceptionPolicy())->assertClear(11));
    }

    public function test_other_customer_receipt_exception_does_not_block(): void
    {
        $this->exception('payments', 2, 'RECEIPT_MISSING');
        $this->exception('ledger_accounts', 1, 'LIABILITY_MISMATCH', 'resolved');
        $this->assess();
        $this->addToAssertionCount(1);
    }

    public function test_own_customer_exception_blocks(): void
    {
        $this->exception('payments', 1, 'RECEIPT_MISSING');
        $this->expectException(ValidationException::class);
        $this->assess();
    }

    public function test_shared_account_exception_blocks(): void
    {
        $this->exception('ledger_accounts', 1, 'LIABILITY_MISMATCH');
        $this->expectException(ValidationException::class);
        $this->assess();
    }

    public function test_missing_payment_reference_blocks(): void
    {
        $this->exception('payments', 999, 'RECEIPT_MISSING');
        $this->expectException(ValidationException::class);
        $this->assess();
    }

    public function test_cross_attribution_exception_blocks_even_for_other_customer(): void
    {
        $this->exception('payments', 2, 'CUSTOMER_ATTRIBUTION_INVALID');
        $this->expectException(ValidationException::class);
        $this->assess();
    }

    public function test_same_customer_other_challenge_blocks(): void
    {
        DB::table('savings_challenges')->insert(['id'=>3,'user_id'=>11]);
        DB::table('payments')->insert(['id'=>3,'user_id'=>11,'savings_challenge_id'=>3]);
        $this->exception('payments', 3, 'PAYMENT_NO_LEDGER');
        $this->expectException(ValidationException::class);
        $this->assess();
    }

    public function test_unknown_payment_exception_blocks(): void
    {
        $this->exception('payments', 2, 'UNRECOGNIZED_FAILURE');
        $this->expectException(ValidationException::class);
        $this->assess();
    }

    public function test_conflicting_owner_blocks(): void
    {
        DB::table('payments')->where('id', 2)->update(['user_id'=>33]);
        $this->exception('payments', 2, 'RECEIPT_MISSING');
        $this->expectException(ValidationException::class);
        $this->assess();
    }
}
