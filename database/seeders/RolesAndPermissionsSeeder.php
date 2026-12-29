<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        //
        // Reset cached roles and permissions
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        //Admin Roles
        $admin = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $adminManager = Role::firstOrCreate(['name' => 'admin manager', 'guard_name' => 'web']);
        $adminEditor = Role::firstOrCreate(['name' => 'admin editor', 'guard_name' => 'web']);

        // Consumer roles
        $customer = Role::firstOrCreate(['name' => 'customer', 'guard_name' => 'web']);

        // Finance roles
        $financeRoles = [
            'Finance Recorder',
            'Finance Verifier',
            'Reconciliation Officer',
            'Finance Approver',
        ];

        $savingsPayoutRoles = [
            'payout_review_officer',
            'payout_approval_officer',
            'payout_manager',
        ];

        foreach ($financeRoles as $financeRole) {
            Role::firstOrCreate(['name' => $financeRole, 'guard_name' => 'web']);
        }

        foreach ($savingsPayoutRoles as $savingsPayoutRole) {
            Role::firstOrCreate(['name' => $savingsPayoutRole, 'guard_name' => 'web']);
        }

        // Staff accounts and role assignments must be provisioned explicitly.
        Role::findOrCreate('super_admin', 'web');
    }
}
