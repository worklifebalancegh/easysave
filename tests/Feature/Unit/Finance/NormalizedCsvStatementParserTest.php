<?php

namespace Tests\Feature\Unit\Finance;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;
use App\Services\Finance\Statements\NormalizedCsvStatementParser;
//use PHPUnit\Framework\TestCase;
use RuntimeException;

class NormalizedCsvStatementParserTest extends TestCase
{
    /**
     * A basic feature test example.
     */
     private string $path;

         protected function setUp(): void
         {
             parent::setUp();

             $this->path = tempnam(
                 sys_get_temp_dir(),
                 'statement_'
             );
         }

         protected function tearDown(): void
         {
             if (is_file($this->path)) {
                 unlink($this->path);
             }

             parent::tearDown();
         }

         public function test_it_parses_valid_transactions(): void
         {
             file_put_contents($this->path, implode("\n", [
                 'provider_transaction_id,transaction_at,direction,amount,description',
                 'TXN001,2026-11-24 08:30:00,credit,200.00,Deposit',
                 'TXN002,2026-11-24 09:30:00,debit,2.00,Charge',
             ]));

             $parser = new NormalizedCsvStatementParser();

             $result = $parser->parse($this->path);

             $this->assertCount(2, $result->transactions);

             $this->assertSame(
                 '200.00',
                 $result->transactions[0]['amount']
             );

             $this->assertSame(
                 'debit',
                 $result->transactions[1]['direction']
             );
         }

         public function test_it_rejects_duplicate_references(): void
         {
             file_put_contents($this->path, implode("\n", [
                 'provider_transaction_id,transaction_at,direction,amount,description',
                 'TXN001,2026-11-24 08:30:00,credit,200.00,Deposit',
                 'TXN001,2026-11-24 09:30:00,credit,200.00,Deposit',
             ]));

             $this->expectException(RuntimeException::class);

             (new NormalizedCsvStatementParser())
                 ->parse($this->path);
         }

         public function test_it_rejects_invalid_directions(): void
         {
             file_put_contents($this->path, implode("\n", [
                 'provider_transaction_id,transaction_at,direction,amount,description',
                 'TXN001,2026-11-24 08:30:00,unknown,200.00,Deposit',
             ]));

             $this->expectException(RuntimeException::class);

             (new NormalizedCsvStatementParser())
                 ->parse($this->path);
         }
         
}
