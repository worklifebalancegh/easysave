<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class ExternalFinancePermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
     public function run(): void
     {
         app(PermissionRegistrar::class)
             ->forgetCachedPermissions();

         $shared = [
             'finance.external-accounts.view',
             'finance.statements.view',
             'finance.external-reconciliation.view',
         ];

         $assignments = [
             'Finance Recorder' => [
                 ...$shared,
                 'finance.external-accounts.create',
                 'finance.statements.import',
             ],

             'Finance Verifier' => [
                 ...$shared,
                 'finance.external-accounts.verify',
                 'finance.statements.verify',
                 'finance.statements.download',
                 'finance.external-matches.view',
                 'finance.external-matches.verify',
                 'finance.external-accounts.reactivate',
                 'finance.external-match-corrections.verify',
             ],

             'Reconciliation Officer' => [
                 ...$shared,
                 'finance.statements.download',
                 'finance.external-matches.view',
                 'finance.external-matches.create',
                 'finance.external-reconciliation.run',
                 'finance.external-match-corrections.create',
             ],

             'Finance Approver' => [
                 ...$shared,
                 'finance.statements.download',
                 'finance.external-matches.view',
                 'finance.external-matches.verify',
                 'finance.external-reconciliation.run',
                 'finance.external-accounts.suspend',
                 'finance.external-accounts.close',
                 'finance.external-match-corrections.verify',
                 'finance.audit.view',
             ],
         ];

         // foreach ($assignments as $roleName => $permissions) {
         //
         //     $role = Role::findByName($roleName, 'web');
         //
         //     foreach ($permissions as $permission) {
         //         Permission::findOrCreate(
         //             $permission,
         //             'web'
         //         );
         //
         //         $role->givePermissionTo($permission);
         //     }
         // }

         foreach ($assignments as $roleName => $permissions) {
            $role = Role::firstOrCreate([
                'name' => $roleName,
                'guard_name' => 'web',
            ]);

            $permissionModels = collect($permissions)->map(
                fn (string $permission) => Permission::firstOrCreate([
                    'name' => $permission,
                    'guard_name' => 'web',
                ])
            );

            $role->syncPermissions($permissionModels);
        }

         app(PermissionRegistrar::class)
             ->forgetCachedPermissions();
     }
}
