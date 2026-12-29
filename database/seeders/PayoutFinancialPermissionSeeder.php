<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class PayoutFinancialPermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)
            ->forgetCachedPermissions();

        $permissions = [

            'savings-payouts.view',

            'savings-payouts.process',

            'savings-payouts.settle',

        ];

        foreach ($permissions as $permission) {

            Permission::findOrCreate(
                $permission,
                'web'
            );

        }

        $processingOfficer = Role::findOrCreate(
            'payout_processing_officer',
            'web'
        );

        $processingOfficer->givePermissionTo([

            'savings-payouts.view',

            'savings-payouts.process',

        ]);

        $settlementOfficer = Role::findOrCreate(
            'payout_settlement_officer',
            'web'
        );

        $settlementOfficer->givePermissionTo([

            'savings-payouts.view',

            'savings-payouts.settle',

        ]);

        app(PermissionRegistrar::class)
            ->forgetCachedPermissions();
    }
}
