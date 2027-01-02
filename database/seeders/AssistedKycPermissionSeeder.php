<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class AssistedKycPermissionSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $role = Role::findByName('customer_onboarding_officer', 'web');
            $allowed = ['customers.onboard', 'kyc.submit-assisted'];
            $actual = $role->permissions()->pluck('name')->all();
            if (!in_array('customers.onboard', $actual, true) || array_diff($actual, $allowed)) {
                throw new \RuntimeException('Review unexpected Customer Onboarding Officer permissions before enabling assisted KYC.');
            }
            $role->givePermissionTo(Permission::findOrCreate('kyc.submit-assisted', 'web'));
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
