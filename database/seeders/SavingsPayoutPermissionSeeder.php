<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class SavingsPayoutPermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)
            ->forgetCachedPermissions();

        $permissions = [
            'savings-payouts.view',
            'savings-payouts.review',
            'savings-payouts.approve',
            'savings-payouts.exceptions.manage',
            'savings-payouts.process',
            'savings-payouts.settle',
        ];

        foreach ($permissions as $permission) {

            Permission::findOrCreate(
                $permission,
                'web'
            );
        }

        $roles = [

            'payout_review_officer' => [
                'savings-payouts.view',
                'savings-payouts.review',
            ],

            'payout_approval_officer' => [
                'savings-payouts.view',
                'savings-payouts.approve',
            ],

            'payout_manager' => [
                'savings-payouts.view',
                'savings-payouts.exceptions.manage',
            ],
        ];

        foreach ($roles as $name => $permissions) {

            $role = Role::findOrCreate(
                $name,
                'web'
            );

            $role->givePermissionTo($permissions);
        }

        app(PermissionRegistrar::class)
            ->forgetCachedPermissions();
    }
}
