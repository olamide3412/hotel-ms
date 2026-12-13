<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Support\PermissionCatalog;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Seed all permissions from PermissionCatalog
        foreach (PermissionCatalog::MODULES as $module => $perms) {
            foreach ($perms as $permName => $label) {
                Permission::updateOrCreate(
                    ['name' => $permName],
                    ['module' => $module, 'label' => $label]
                );
            }
        }

        $allPermissionIds = Permission::pluck('id')->all();

        // 2. Seed default role templates (only sync permissions if role is newly created so admin customizations are preserved)
        foreach (PermissionCatalog::DEFAULT_ROLES as $roleName => $config) {
            $role = Role::firstOrCreate(
                ['slug' => $config['slug']],
                [
                    'name'        => $roleName,
                    'description' => $config['description'],
                    'is_system'   => $config['is_system'] ?? false,
                ]
            );

            if ($role->wasRecentlyCreated || $role->permissions()->count() === 0) {
                if ($config['permissions'] === '__ALL__') {
                    $role->permissions()->sync($allPermissionIds);
                } else {
                    $role->syncPermissions($config['permissions']);
                }
            }
        }
    }
}
