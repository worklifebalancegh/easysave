<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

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

        // Create test admin users
        $adminUser = User::firstOrCreate(
            ['email' => 'easysave@mail.com'],
            [
                'name' => 'easysaveadmin',
                'phone' => '0553605571',
                'email_verified_at' => now(),
                'password' => Hash::make('password'),
            ]
        );

        $adminUser1 = User::firstOrCreate(
            ['email' => 'easysave2@mail.com'],
            [
                'name' => 'easysaveadmin2',
                'phone' => '0553605572',
                'email_verified_at' => now(),
                'password' => Hash::make('password'),
            ]
        );

        $adminUser2 = User::firstOrCreate(
            ['email' => 'easysave3@mail.com'],
            [
                'name' => 'easysaveadmin3',
                'phone' => '0553605112',
                'email_verified_at' => now(),
                'password' => Hash::make('password'),
            ]
        );

        $adminUser3 = User::firstOrCreate(
            ['email' => 'easysave4@mail.com'],
            [
                'name' => 'easysaveadmin4',
                'phone' => '0553602212',
                'email_verified_at' => now(),
                'password' => Hash::make('password'),
            ]
        );

        // Assign admin and all finance roles to each test admin account
        $rolesForAdmins = [
            'admin',
            ...$financeRoles,
            ...$savingsPayoutRoles,
        ];

        foreach ([$adminUser, $adminUser1, $adminUser2, $adminUser3] as $user) {
            $user->assignRole($rolesForAdmins);
        }

    }
}
