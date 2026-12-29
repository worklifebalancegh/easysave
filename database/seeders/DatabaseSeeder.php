<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        // User::factory()->create([
        //     'name' => 'Test User',
        //     'email' => 'test@example.com',
        // ]);

        $this->call(RolesAndPermissionsSeeder::class);
        $this->call(ExternalFinancePermissionSeeder::class);
        $this->call(SavingsPayoutPermissionSeeder::class);
        $this->call(SupportPermissionSeeder::class);
        $this->call(AdminPermissionSeeder::class);
        $this->call(PayoutFinancialPermissionSeeder::class);
        $this->call(OperationalAccessSeeder::class);
        $this->call(SavingsProductSeeder::class);
        $this->call(LedgerAccountSeeder::class);
        
    }
}
