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

        $models = [
            'Branch',
            'User',
            'Setting',
            'Activity',
            'Role',
            'Department',
            'Unit',
            'Grade',
            'EmploymentType',
            'Position',
            'Employee',
            'Employment',
            'EmployeeDocument',
            'BranchTransfer',
        ];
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

        $customPermissions = ['Approve:BranchTransfer'];
        foreach ($customPermissions as $customPermission) {
            Permission::query()->firstOrCreate([
                'name' => $customPermission,
                'guard_name' => 'web',
            ]);
            $allPermissions[] = $customPermission;
        }

        $readOnlyPhase2 = [
            'ViewAny:Department', 'View:Department',
            'ViewAny:Unit', 'View:Unit',
            'ViewAny:Grade', 'View:Grade',
            'ViewAny:EmploymentType', 'View:EmploymentType',
            'ViewAny:Position', 'View:Position',
            'ViewAny:Employee', 'View:Employee',
            'ViewAny:Employment', 'View:Employment',
            'ViewAny:EmployeeDocument', 'View:EmployeeDocument',
            'ViewAny:BranchTransfer', 'View:BranchTransfer',
        ];

        $branchCrudPhase2 = [
            'ViewAny:Department', 'View:Department', 'Create:Department', 'Update:Department', 'Delete:Department',
            'ViewAny:Unit', 'View:Unit', 'Create:Unit', 'Update:Unit', 'Delete:Unit',
            'ViewAny:Grade', 'View:Grade',
            'ViewAny:EmploymentType', 'View:EmploymentType',
            'ViewAny:Position', 'View:Position', 'Create:Position', 'Update:Position', 'Delete:Position',
            'ViewAny:Employee', 'View:Employee', 'Create:Employee', 'Update:Employee', 'Delete:Employee',
            'ViewAny:Employment', 'View:Employment', 'Create:Employment', 'Update:Employment', 'Delete:Employment',
            'ViewAny:EmployeeDocument', 'View:EmployeeDocument', 'Create:EmployeeDocument', 'Delete:EmployeeDocument',
            'ViewAny:BranchTransfer', 'View:BranchTransfer', 'Create:BranchTransfer', 'Delete:BranchTransfer',
        ];

        $rolePermissionsMap = [
            SystemRole::SuperAdmin->value => $allPermissions,
            SystemRole::HrPpn->value => array_merge([
                'ViewAny:Branch', 'View:Branch', 'Create:Branch', 'Update:Branch',
                'ViewAny:User', 'View:User', 'Create:User', 'Update:User', 'Delete:User',
                'ViewAny:Setting', 'View:Setting', 'Create:Setting', 'Update:Setting', 'Delete:Setting',
                'ViewAny:Activity', 'View:Activity',
                'ViewAny:Role', 'View:Role',
                'Create:Grade', 'Update:Grade', 'Delete:Grade',
                'Create:EmploymentType', 'Update:EmploymentType', 'Delete:EmploymentType',
                'Approve:BranchTransfer',
            ], $branchCrudPhase2),
            SystemRole::BranchAdmin->value => array_merge([
                'ViewAny:Branch', 'View:Branch', 'Update:Branch',
                'ViewAny:User', 'View:User', 'Create:User', 'Update:User', 'Delete:User',
                'ViewAny:Setting', 'View:Setting', 'Create:Setting', 'Update:Setting', 'Delete:Setting',
                'ViewAny:Activity', 'View:Activity',
                'ViewAny:Role', 'View:Role',
            ], $branchCrudPhase2),
            SystemRole::PayrollOfficer->value => array_merge([
                'ViewAny:Branch', 'View:Branch',
                'ViewAny:User', 'View:User',
                'ViewAny:Setting', 'View:Setting',
            ], $readOnlyPhase2),
            SystemRole::BranchApprover->value => array_merge([
                'ViewAny:Branch', 'View:Branch',
                'ViewAny:User', 'View:User',
                'ViewAny:Setting', 'View:Setting',
                'ViewAny:Activity', 'View:Activity',
            ], $readOnlyPhase2),
            SystemRole::Supervisor->value => [
                'ViewAny:User', 'View:User',
                'ViewAny:Department', 'View:Department',
                'ViewAny:Unit', 'View:Unit',
                'ViewAny:Position', 'View:Position',
                'ViewAny:Employee', 'View:Employee',
                'ViewAny:Employment', 'View:Employment',
            ],
            SystemRole::Staff->value => [],
            SystemRole::Auditor->value => array_merge([
                'ViewAny:Branch', 'View:Branch',
                'ViewAny:User', 'View:User',
                'ViewAny:Setting', 'View:Setting',
                'ViewAny:Activity', 'View:Activity',
                'ViewAny:Role', 'View:Role',
            ], $readOnlyPhase2),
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
