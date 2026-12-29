<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class OperationalAccessSeeder extends Seeder
{
    public function run(): void
    {
        // Preserve explicit existing grants; never infer grants from the old Gate bypass.
        $this->call(AdminPermissionSeeder::class);
        $this->call(SupportPermissionSeeder::class);
        $this->call(SavingsPayoutPermissionSeeder::class);
        $this->call(PayoutFinancialPermissionSeeder::class);
        Role::findOrCreate('super_admin', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
