<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\LedgerAccount;

class LedgerAccountSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
     public function run(): void
     {
         foreach ([
             ['1001', 'Mobile Money Receiving Wallet', 'asset'],
             ['2001', 'Customer Savings Liability', 'liability'],
         ] as [$code, $name, $type]) {
             LedgerAccount::query()->firstOrCreate(
                 ['code' => $code],
                 [
                     'name' => $name,
                     'type' => $type,
                     'currency' => 'GHS',
                 ]
             );
         }
     }

}
