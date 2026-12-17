<?php

declare(strict_types=1);

namespace App\Actions\Organization;

use App\Enums\SystemRole;
use App\Models\Branch;
use App\Models\Role;
use App\Services\SettingsService;
use App\Support\BranchContext;
use Filament\Facades\Filament;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class ProvisionBranchDefaultsAction
{
    public function execute(Branch $branch): void
    {
        $this->provisionRolesForBranch($branch);
        $this->provisionStarterSettings($branch);
    }

    public function provisionRolesForBranch(Branch $branch, bool $pruneUnknownRoles = false): void
    {
        $registrar = app(PermissionRegistrar::class);
        $previousTeamId = $registrar->getPermissionsTeamId();
        $rolePermissionsMap = $this->ensurePermissionsAndBuildMap();

        try {
            $registrar->setPermissionsTeamId($branch->getKey());

            if ($pruneUnknownRoles) {
                Role::query()
                    ->where('branch_id', $branch->getKey())
                    ->whereNotIn('name', array_keys($rolePermissionsMap))
                    ->delete();
            }

            foreach ($rolePermissionsMap as $roleName => $permissions) {
                /** @var Role $role */
                $role = Role::query()->firstOrCreate([
                    'name' => $roleName,
                    'guard_name' => 'web',
                    'branch_id' => $branch->getKey(),
                ]);

                $role->syncPermissions($permissions);
            }
        } finally {
            $registrar->setPermissionsTeamId($previousTeamId);
            $registrar->forgetCachedPermissions();
        }
    }

    public function ensureBranchRoleWithPermissions(int $branchId, string $roleName): Role
    {
        $registrar = app(PermissionRegistrar::class);
        $previousTeamId = $registrar->getPermissionsTeamId();
        $rolePermissionsMap = $this->ensurePermissionsAndBuildMap();

        try {
            $registrar->setPermissionsTeamId($branchId);

            /** @var Role|null $existing */
            $existing = Role::query()
                ->where('name', $roleName)
                ->where('guard_name', 'web')
                ->where('branch_id', $branchId)
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            /** @var Role $role */
            $role = Role::query()->create([
                'name' => $roleName,
                'guard_name' => 'web',
                'branch_id' => $branchId,
            ]);

            if (array_key_exists($roleName, $rolePermissionsMap)) {
                $role->syncPermissions($rolePermissionsMap[$roleName]);
            }

            return $role;
        } finally {
            $registrar->setPermissionsTeamId($previousTeamId);
            $registrar->forgetCachedPermissions();
        }
    }

    public function provisionStarterSettings(Branch $branch): void
    {
        $settings = app(SettingsService::class);
        $previousTenant = Filament::getTenant();

        try {
            Filament::setTenant(null, isQuiet: true);

            app(BranchContext::class)->withoutTenancy(function () use ($settings, $branch): void {
                $settings->set(
                    group: 'organization',
                    key: 'working_hours_per_day',
                    value: 8,
                    branchId: $branch->getKey(),
                    type: 'integer',
                    descriptionMs: 'Bilangan jam bekerja rasmi sehari bagi cawangan ini.',
                    descriptionEn: 'Official working hours per day for this branch.',
                );

                $settings->set(
                    group: 'general',
                    key: 'branch_display_tagline',
                    value: $branch->name,
                    branchId: $branch->getKey(),
                    type: 'string',
                    descriptionMs: 'Nama paparan cawangan pada dokumen rasmi.',
                    descriptionEn: 'Branch display name on official documents.',
                );
            });
        } finally {
            Filament::setTenant($previousTenant, isQuiet: true);
        }
    }

    /**
     * @return array<string, list<string>>
     */
    public function ensurePermissionsAndBuildMap(): array
    {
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

        /** @var list<string> $allPermissions */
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

        $adminPermissions = array_merge([
            'ViewAny:Branch', 'View:Branch', 'Update:Branch',
            'ViewAny:User', 'View:User', 'Create:User', 'Update:User', 'Delete:User',
            'ViewAny:Setting', 'View:Setting', 'Create:Setting', 'Update:Setting', 'Delete:Setting',
            'ViewAny:Activity', 'View:Activity',
            'ViewAny:Role', 'View:Role',
        ], $branchCrudPhase2);

        return [
            SystemRole::SuperAdmin->value => $allPermissions,
            SystemRole::HrPpn->value => $adminPermissions,
            SystemRole::BranchAdmin->value => $adminPermissions,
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
    }
}
