<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class SupportPermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)
            ->forgetCachedPermissions();

        $officerPermissions = [
            'support.tickets.view',
            'support.tickets.reply',
            'support.tickets.resolve',
            'support.attachments.download',
        ];

        $managerPermissions = [
            ...$officerPermissions,
            'support.tickets.assign',
            'support.tickets.prioritize',
        ];

        foreach ($managerPermissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $officer = Role::findOrCreate(
            'support_officer',
            'web'
        );

        $officer->givePermissionTo($officerPermissions);

        $manager = Role::findOrCreate(
            'support_manager',
            'web'
        );

        $manager->givePermissionTo($managerPermissions);

        $admin = Role::findOrCreate('admin', 'web');

        $admin->givePermissionTo($managerPermissions);

        app(PermissionRegistrar::class)
            ->forgetCachedPermissions();
    }
}
