<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class StaffPermissionSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $marker = Role::findOrCreate('staff', 'web');
            if ($marker->permissions()->exists()) throw new \RuntimeException('The reserved staff marker role must have no permissions.');
            foreach (config('staff.extra_permissions') as $permission) Permission::findOrCreate($permission, 'web');
            foreach (config('staff.roles') as $name => $permissions) {
                $role = Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
                $models = collect($permissions)->map(fn ($permission) => Permission::findOrCreate($permission, 'web'));
                if ($role->wasRecentlyCreated) $role->syncPermissions($models);
            }
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
