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
            'EmployeeTraining',
            'EmployeeEquipment',
            'EmployeeDisciplinaryRecord',
            'BranchTransfer',
            'AllowanceType',
            'DeductionType',
            'EmployeeAllowance',
            'EmployeeDeduction',
            'StatutoryRateTable',
            'PayrollRun',
            'PayrollItem',
            'PublicHoliday',
            'LeaveType',
            'LeavePolicy',
            'LeaveEntitlement',
            'LeaveApplication',
            'OvertimeRequest',
            'ProfileUpdateRequest',
            'Tp1Declaration',
            'ClaimType',
            'Claim',
            'AttendanceLog',
            'LetterTemplate',
            'GeneratedLetter',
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

        $customPermissions = [
            'Approve:BranchTransfer',
            'Compute:PayrollRun',
            'Approve:PayrollRun',
            'Lock:PayrollRun',
            'Approve:LeaveApplication',
            'Adjust:LeaveEntitlement',
            'Approve:OvertimeRequest',
            'Approve:ProfileUpdateRequest',
            'Approve:Tp1Declaration',
            'Approve:Claim',
        ];
        foreach ($customPermissions as $customPermission) {
            Permission::query()->firstOrCreate([
                'name' => $customPermission,
                'guard_name' => 'web',
            ]);
            $allPermissions[] = $customPermission;
        }

        $branchCrudPhase2 = [
            'ViewAny:Department', 'View:Department', 'Create:Department', 'Update:Department', 'Delete:Department',
            'ViewAny:Unit', 'View:Unit', 'Create:Unit', 'Update:Unit', 'Delete:Unit',
            'ViewAny:Grade', 'View:Grade',
            'ViewAny:EmploymentType', 'View:EmploymentType',
            'ViewAny:Position', 'View:Position', 'Create:Position', 'Update:Position', 'Delete:Position',
            'ViewAny:Employee', 'View:Employee', 'Create:Employee', 'Update:Employee', 'Delete:Employee',
            'ViewAny:Employment', 'View:Employment', 'Create:Employment', 'Update:Employment', 'Delete:Employment',
            'ViewAny:EmployeeDocument', 'View:EmployeeDocument', 'Create:EmployeeDocument', 'Delete:EmployeeDocument',
            'ViewAny:EmployeeTraining', 'View:EmployeeTraining', 'Create:EmployeeTraining', 'Update:EmployeeTraining', 'Delete:EmployeeTraining',
            'ViewAny:EmployeeEquipment', 'View:EmployeeEquipment', 'Create:EmployeeEquipment', 'Update:EmployeeEquipment', 'Delete:EmployeeEquipment',
            'ViewAny:EmployeeDisciplinaryRecord', 'View:EmployeeDisciplinaryRecord', 'Create:EmployeeDisciplinaryRecord', 'Update:EmployeeDisciplinaryRecord', 'Delete:EmployeeDisciplinaryRecord',
            'ViewAny:BranchTransfer', 'View:BranchTransfer', 'Create:BranchTransfer', 'Delete:BranchTransfer',
            'ViewAny:AllowanceType', 'View:AllowanceType', 'Create:AllowanceType', 'Update:AllowanceType', 'Delete:AllowanceType',
            'ViewAny:DeductionType', 'View:DeductionType', 'Create:DeductionType', 'Update:DeductionType', 'Delete:DeductionType',
            'ViewAny:EmployeeAllowance', 'View:EmployeeAllowance', 'Create:EmployeeAllowance', 'Update:EmployeeAllowance', 'Delete:EmployeeAllowance',
            'ViewAny:EmployeeDeduction', 'View:EmployeeDeduction', 'Create:EmployeeDeduction', 'Update:EmployeeDeduction', 'Delete:EmployeeDeduction',
            'ViewAny:PayrollRun', 'View:PayrollRun', 'Create:PayrollRun', 'Update:PayrollRun', 'Delete:PayrollRun',
            'Compute:PayrollRun', 'Approve:PayrollRun', 'Lock:PayrollRun',
            'ViewAny:PayrollItem', 'View:PayrollItem',
            'ViewAny:PublicHoliday', 'View:PublicHoliday', 'Create:PublicHoliday', 'Update:PublicHoliday', 'Delete:PublicHoliday',
            'ViewAny:LeaveType', 'View:LeaveType', 'Create:LeaveType', 'Update:LeaveType', 'Delete:LeaveType',
            'ViewAny:LeavePolicy', 'View:LeavePolicy', 'Create:LeavePolicy', 'Update:LeavePolicy', 'Delete:LeavePolicy',
            'ViewAny:LeaveEntitlement', 'View:LeaveEntitlement', 'Create:LeaveEntitlement', 'Update:LeaveEntitlement', 'Adjust:LeaveEntitlement',
            'ViewAny:LeaveApplication', 'View:LeaveApplication', 'Create:LeaveApplication', 'Update:LeaveApplication', 'Delete:LeaveApplication', 'Approve:LeaveApplication',
            'ViewAny:OvertimeRequest', 'View:OvertimeRequest', 'Create:OvertimeRequest', 'Update:OvertimeRequest', 'Delete:OvertimeRequest', 'Approve:OvertimeRequest',
            'ViewAny:ProfileUpdateRequest', 'View:ProfileUpdateRequest', 'Create:ProfileUpdateRequest', 'Delete:ProfileUpdateRequest', 'Approve:ProfileUpdateRequest',
            'ViewAny:Tp1Declaration', 'View:Tp1Declaration', 'Create:Tp1Declaration', 'Approve:Tp1Declaration',
            'ViewAny:ClaimType', 'View:ClaimType', 'Create:ClaimType', 'Update:ClaimType', 'Delete:ClaimType',
            'ViewAny:Claim', 'View:Claim', 'Create:Claim', 'Delete:Claim', 'Approve:Claim',
            'ViewAny:AttendanceLog', 'View:AttendanceLog', 'Create:AttendanceLog',
            'ViewAny:LetterTemplate', 'View:LetterTemplate', 'Create:LetterTemplate', 'Update:LetterTemplate', 'Delete:LetterTemplate',
            'ViewAny:GeneratedLetter', 'View:GeneratedLetter', 'Create:GeneratedLetter',
        ];

        $rolePermissionsMap = [
            SystemRole::SuperAdmin->value => $allPermissions,
            SystemRole::HrPpn->value => array_merge([
                'ViewAny:Branch', 'View:Branch', 'Update:Branch',
                'ViewAny:User', 'View:User', 'Create:User', 'Update:User', 'Delete:User',
                'ViewAny:Setting', 'View:Setting', 'Create:Setting', 'Update:Setting', 'Delete:Setting',
                'ViewAny:Activity', 'View:Activity',
                'ViewAny:Role', 'View:Role',
            ], $branchCrudPhase2),
            SystemRole::BranchAdmin->value => array_merge([
                'ViewAny:Branch', 'View:Branch', 'Update:Branch',
                'ViewAny:User', 'View:User', 'Create:User', 'Update:User', 'Delete:User',
                'ViewAny:Setting', 'View:Setting', 'Create:Setting', 'Update:Setting', 'Delete:Setting',
                'ViewAny:Activity', 'View:Activity',
                'ViewAny:Role', 'View:Role',
            ], $branchCrudPhase2),
            SystemRole::Staff->value => [
                'ViewAny:PayrollItem',
                'View:PayrollItem',
                'ViewAny:PublicHoliday',
                'View:PublicHoliday',
                'ViewAny:LeaveEntitlement',
                'View:LeaveEntitlement',
                'ViewAny:LeaveApplication',
                'View:LeaveApplication',
                'Create:LeaveApplication',
                'Delete:LeaveApplication',
                'ViewAny:OvertimeRequest',
                'View:OvertimeRequest',
                'Create:OvertimeRequest',
                'Delete:OvertimeRequest',
                'ViewAny:ProfileUpdateRequest',
                'View:ProfileUpdateRequest',
                'Create:ProfileUpdateRequest',
                'Delete:ProfileUpdateRequest',
                'ViewAny:Tp1Declaration',
                'View:Tp1Declaration',
                'Create:Tp1Declaration',
                'ViewAny:Claim',
                'View:Claim',
                'Create:Claim',
                'Delete:Claim',
                'ViewAny:AttendanceLog',
                'View:AttendanceLog',
                'Create:AttendanceLog',
            ],
        ];

        $branches = Branch::query()->get();

        foreach ($branches as $branch) {
            app(PermissionRegistrar::class)->setPermissionsTeamId($branch->getKey());

            Role::query()
                ->where('branch_id', $branch->getKey())
                ->whereNotIn('name', array_keys($rolePermissionsMap))
                ->delete();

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
