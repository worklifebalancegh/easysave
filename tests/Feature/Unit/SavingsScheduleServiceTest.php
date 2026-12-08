<?php

namespace Tests\Feature\Unit;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;
use App\Models\SavingsProduct;
use App\Services\SavingsScheduleService;

class SavingsScheduleServiceTest extends TestCase
{
    /**
     * A basic feature test example.
     */
     private SavingsScheduleService $service;

     protected function setUp(): void
     {
         parent::setUp();

         $this->service = new SavingsScheduleService();
     }

     private function product(
         int $periods,
         string $frequency,
         string $rule
     ): SavingsProduct {
         $product = new SavingsProduct();

         $product->forceFill([
             'name' => 'Test Challenge',
             'code' => 'TEST',
             'category' => 'annual',
             'frequency' => $frequency,
             'amount_rule' => $rule,
             'start_rule' => 'flexible',
             'periods' => $periods,
             'minimum_amount' => '1.00',
         ]);

         return $product;
     }

     public function test_52_week_incremental_total(): void
     {
         $result = $this->service->generate(
             $this->product(52, 'weekly', 'incremental'),
             '10.00',
             '2027-01-01'
         );

         $this->assertSame('13780.00', $result['target_amount']);
         $this->assertCount(52, $result['schedules']);
         $this->assertSame(
             '520.00',
             $result['schedules'][51]['expected_amount']
         );
     }

     public function test_30_day_incremental_total(): void
     {
         $result = $this->service->generate(
             $this->product(30, 'daily', 'incremental'),
             '10.00',
             '2027-01-01'
         );

         $this->assertSame('4650.00', $result['target_amount']);
         $this->assertCount(30, $result['schedules']);
     }

     public function test_12_month_fixed_total(): void
     {
         $result = $this->service->generate(
             $this->product(12, 'monthly', 'fixed'),
             '200.00',
             '2027-01-01'
         );

         $this->assertSame('2400.00', $result['target_amount']);
         $this->assertCount(12, $result['schedules']);
     }

}
