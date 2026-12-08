<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\SavingsProduct;


class SavingsProductSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
     public function run(): void
     {
         $products = [
             ['52W-MAIN', '52 Weeks Main', 'annual', 'weekly', 'incremental', 'calendar_year', 52],
             ['52W-DYN', '52 Weeks Dynamic', 'annual', 'weekly', 'incremental', 'flexible', 52],
             ['52W-STATIC-MAIN', '52 Weeks Static Main', 'annual', 'weekly', 'fixed', 'calendar_year', 52],
             ['52W-STATIC-DYN', '52 Weeks Static Dynamic', 'annual', 'weekly', 'fixed', 'flexible', 52],

             ['365D-MAIN', '365 Days Main', 'annual', 'daily', 'fixed', 'calendar_year', 365],
             ['365D-DYN', '365 Days Dynamic', 'annual', 'daily', 'fixed', 'flexible', 365],

             ['12M-MAIN', '12 Months Main', 'monthly', 'monthly', 'fixed', 'calendar_year', 12],
             ['12M-DYN', '12 Months Dynamic', 'monthly', 'monthly', 'fixed', 'flexible', 12],

             ['30D-MAIN', '30 Days Main', 'monthly', 'daily', 'incremental', 'calendar_month', 30],
             ['30D-DYN', '30 Days Dynamic', 'monthly', 'daily', 'incremental', 'flexible', 30],
             ['30D-STATIC-MAIN', '30 Days Static Main', 'monthly', 'daily', 'fixed', 'calendar_month', 30],
             ['30D-STATIC-DYN', '30 Days Static Dynamic', 'monthly', 'daily', 'fixed', 'flexible', 30],
         ];

         foreach ($products as [
             $code, $name, $category, $frequency,
             $amountRule, $startRule, $periods
         ]) {
             SavingsProduct::firstOrCreate(
                 ['code' => $code],
                 [
                     'name' => $name,
                     'category' => $category,
                     'frequency' => $frequency,
                     'amount_rule' => $amountRule,
                     'start_rule' => $startRule,
                     'periods' => $periods,
                     'minimum_amount' => '1.00',
                     'status' => 'draft',
                 ]
             );
         }
     }
}
