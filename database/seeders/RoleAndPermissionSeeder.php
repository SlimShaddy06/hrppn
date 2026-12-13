<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\SystemRole;
use App\Models\Branch;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class RoleAndPermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $models = ['Branch', 'User', 'Setting', 'Activity', 'Role'];
        $actions = ['ViewAny', 'View', 'Create', 'Update', 'Delete', 'Restore', 'ForceDelete'];

        $allPermissions = [];
        foreach ($models as $model) {
            foreach ($actions as $action) {
                if ($model === 'Activity' && ! in_array($action, ['ViewAny', 'View'], true)) {
                    continue;
                }

                $name = "{$action}:{$model}";
                Permission::query()->firstOrCreate([
                    'name' => $name,
                    'guard_name' => 'web',
                ]);
                $allPermissions[] = $name;
            }
        }

        $rolePermissionsMap = [
            SystemRole::SuperAdmin->value => $allPermissions,
            SystemRole::HrPpn->value => [
                'ViewAny:Branch', 'View:Branch', 'Create:Branch', 'Update:Branch',
                'ViewAny:User', 'View:User', 'Create:User', 'Update:User', 'Delete:User',
                'ViewAny:Setting', 'View:Setting', 'Create:Setting', 'Update:Setting', 'Delete:Setting',
                'ViewAny:Activity', 'View:Activity',
                'ViewAny:Role', 'View:Role',
            ],
            SystemRole::BranchAdmin->value => [
                'ViewAny:Branch', 'View:Branch', 'Update:Branch',
                'ViewAny:User', 'View:User', 'Create:User', 'Update:User', 'Delete:User',
                'ViewAny:Setting', 'View:Setting', 'Create:Setting', 'Update:Setting', 'Delete:Setting',
                'ViewAny:Activity', 'View:Activity',
                'ViewAny:Role', 'View:Role',
            ],
            SystemRole::PayrollOfficer->value => [
                'ViewAny:Branch', 'View:Branch',
                'ViewAny:User', 'View:User',
                'ViewAny:Setting', 'View:Setting',
            ],
            SystemRole::BranchApprover->value => [
                'ViewAny:Branch', 'View:Branch',
                'ViewAny:User', 'View:User',
                'ViewAny:Setting', 'View:Setting',
                'ViewAny:Activity', 'View:Activity',
            ],
            SystemRole::Supervisor->value => [
                'ViewAny:User', 'View:User',
            ],
            SystemRole::Staff->value => [],
            SystemRole::Auditor->value => [
                'ViewAny:Branch', 'View:Branch',
                'ViewAny:User', 'View:User',
                'ViewAny:Setting', 'View:Setting',
                'ViewAny:Activity', 'View:Activity',
                'ViewAny:Role', 'View:Role',
            ],
        ];

        $branches = Branch::query()->get();

        foreach ($branches as $branch) {
            app(PermissionRegistrar::class)->setPermissionsTeamId($branch->getKey());

            foreach ($rolePermissionsMap as $roleName => $permissions) {
                /** @var Role $role */
                $role = Role::query()->firstOrCreate([
                    'name' => $roleName,
                    'guard_name' => 'web',
                    'branch_id' => $branch->getKey(),
                ]);

                $role->syncPermissions($permissions);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
