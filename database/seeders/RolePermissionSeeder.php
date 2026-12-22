<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;

/**
 * Permission catalogue and role definitions, driven by config/saccos.php.
 */
class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        Model::unguarded(function () {
            $permissionIds = [];

            foreach (config('saccos.permission_groups') as $group => $permissions) {
                foreach ($permissions as $slug => $name) {
                    $permission = Permission::query()->updateOrCreate(
                        ['slug' => $slug],
                        ['name' => $name, 'group' => $group, 'description' => $name],
                    );

                    $permissionIds[$slug] = $permission->id;
                }
            }

            foreach (config('saccos.roles') as $slug => $definition) {
                $role = Role::query()->updateOrCreate(
                    ['slug' => $slug],
                    [
                        'name' => $definition['name'],
                        'description' => $definition['name'].' — seeded system role',
                        'dashboard' => $definition['dashboard'],
                        'is_system' => true,
                        'approval_limit' => $definition['approval_limit'] ?? 0,
                    ],
                );

                $granted = $definition['permissions'] === ['*']
                    ? array_values($permissionIds)
                    : array_values(array_filter(array_map(
                        fn (string $permission) => $permissionIds[$permission] ?? null,
                        $definition['permissions'],
                    )));

                $role->permissions()->sync($granted);
            }
        });
    }
}
