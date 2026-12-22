<?php

declare(strict_types=1);

namespace App\Actions\Organization;

use App\Enums\SystemRole;
use App\Models\Branch;
use App\Models\ClaimType;
use App\Models\LeavePolicy;
use App\Models\LeaveType;
use App\Models\Role;
use App\Services\SettingsService;
use App\Support\BranchContext;
use Closure;
use Filament\Facades\Filament;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class ProvisionBranchDefaultsAction
{
    public function execute(Branch $branch): void
    {
        $this->provisionRolesForBranch($branch);
        $this->provisionStarterSettings($branch);
        $this->provisionLeaveDefaults($branch);
        $this->provisionClaimDefaults($branch);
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

        $this->withoutBranchScoping(function () use ($settings, $branch): void {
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
    }

    public function provisionLeaveDefaults(Branch $branch): void
    {
        $types = [
            [
                'code' => 'AL',
                'name_ms' => 'Cuti Tahunan',
                'name_en' => 'Annual Leave',
                'is_paid' => true,
                'requires_document' => false,
                'allow_half_day' => true,
                'allow_carry_forward' => true,
                'max_carry_forward_days' => 5.0,
                'gender_restriction' => null,
                'default_days' => 14.0,
            ],
            [
                'code' => 'MC',
                'name_ms' => 'Cuti Sakit',
                'name_en' => 'Medical Leave',
                'is_paid' => true,
                'requires_document' => true,
                'allow_half_day' => false,
                'allow_carry_forward' => false,
                'max_carry_forward_days' => 0.0,
                'gender_restriction' => null,
                'default_days' => 14.0,
            ],
            [
                'code' => 'HL',
                'name_ms' => 'Cuti Hospitalisasi',
                'name_en' => 'Hospitalization Leave',
                'is_paid' => true,
                'requires_document' => true,
                'allow_half_day' => false,
                'allow_carry_forward' => false,
                'max_carry_forward_days' => 0.0,
                'gender_restriction' => null,
                'default_days' => 60.0,
            ],
            [
                'code' => 'MAT',
                'name_ms' => 'Cuti Bersalin',
                'name_en' => 'Maternity Leave',
                'is_paid' => true,
                'requires_document' => true,
                'allow_half_day' => false,
                'allow_carry_forward' => false,
                'max_carry_forward_days' => 0.0,
                'gender_restriction' => 'female',
                'default_days' => 98.0,
            ],
            [
                'code' => 'PAT',
                'name_ms' => 'Cuti Paterniti',
                'name_en' => 'Paternity Leave',
                'is_paid' => true,
                'requires_document' => true,
                'allow_half_day' => false,
                'allow_carry_forward' => false,
                'max_carry_forward_days' => 0.0,
                'gender_restriction' => 'male',
                'default_days' => 7.0,
            ],
            [
                'code' => 'EL',
                'name_ms' => 'Cuti Kecemasan',
                'name_en' => 'Emergency Leave',
                'is_paid' => true,
                'requires_document' => false,
                'allow_half_day' => true,
                'allow_carry_forward' => false,
                'max_carry_forward_days' => 0.0,
                'gender_restriction' => null,
                'default_days' => 3.0,
            ],
            [
                'code' => 'CL',
                'name_ms' => 'Cuti Ehsan / Kematian',
                'name_en' => 'Compassionate Leave',
                'is_paid' => true,
                'requires_document' => false,
                'allow_half_day' => false,
                'allow_carry_forward' => false,
                'max_carry_forward_days' => 0.0,
                'gender_restriction' => null,
                'default_days' => 3.0,
            ],
            [
                'code' => 'HAJJ',
                'name_ms' => 'Cuti Haji / Umrah',
                'name_en' => 'Hajj / Umrah Leave',
                'is_paid' => true,
                'requires_document' => true,
                'allow_half_day' => false,
                'allow_carry_forward' => false,
                'max_carry_forward_days' => 0.0,
                'gender_restriction' => null,
                'default_days' => 40.0,
            ],
            [
                'code' => 'UL',
                'name_ms' => 'Cuti Tanpa Gaji',
                'name_en' => 'Unpaid Leave',
                'is_paid' => false,
                'requires_document' => false,
                'allow_half_day' => true,
                'allow_carry_forward' => false,
                'max_carry_forward_days' => 0.0,
                'gender_restriction' => null,
                'default_days' => 0.0,
            ],
            [
                'code' => 'RL',
                'name_ms' => 'Cuti Gantian',
                'name_en' => 'Replacement Leave',
                'is_paid' => true,
                'requires_document' => false,
                'allow_half_day' => true,
                'allow_carry_forward' => false,
                'max_carry_forward_days' => 0.0,
                'gender_restriction' => null,
                'default_days' => 0.0,
            ],
        ];

        $this->withoutBranchScoping(function () use ($branch, $types): void {
            foreach ($types as $typeData) {
                LeaveType::query()
                    ->withoutGlobalScope('branch')
                    ->updateOrCreate(
                        ['branch_id' => $branch->getKey(), 'code' => $typeData['code']],
                        array_merge($typeData, [
                            'branch_id' => $branch->getKey(),
                            'is_active' => true,
                        ]),
                    );
            }

            /** @var LeaveType $annual */
            $annual = LeaveType::query()
                ->withoutGlobalScope('branch')
                ->where('branch_id', $branch->getKey())
                ->where('code', 'AL')
                ->firstOrFail();

            $policies = [
                ['min_service_years' => 0, 'max_service_years' => 1, 'annual_days' => 14.0],
                ['min_service_years' => 2, 'max_service_years' => 4, 'annual_days' => 16.0],
                ['min_service_years' => 5, 'max_service_years' => null, 'annual_days' => 20.0],
            ];

            foreach ($policies as $policy) {
                LeavePolicy::query()
                    ->withoutGlobalScope('branch')
                    ->updateOrCreate(
                        [
                            'branch_id' => $branch->getKey(),
                            'leave_type_id' => $annual->getKey(),
                            'employment_type_id' => null,
                            'min_service_years' => $policy['min_service_years'],
                        ],
                        [
                            'branch_id' => $branch->getKey(),
                            'max_service_years' => $policy['max_service_years'],
                            'annual_days' => $policy['annual_days'],
                            'prorate_new_joiner' => false,
                            'is_active' => true,
                        ],
                    );
            }
        });
    }

    public function provisionClaimDefaults(Branch $branch): void
    {
        $claimTypes = [
            [
                'code' => 'MILEAGE',
                'name_ms' => 'Perjalanan / Mileage',
                'name_en' => 'Mileage / Travel',
                'is_mileage' => true,
                'mileage_tiers' => [
                    ['up_to_km' => 500, 'rate_sen' => 85],
                    ['up_to_km' => null, 'rate_sen' => 65],
                ],
                'annual_limit_sen' => 0,
                'requires_receipt' => false,
            ],
            [
                'code' => 'MEAL',
                'name_ms' => 'Elaun Makan Tugas Rasmi',
                'name_en' => 'Official Meal Allowance',
                'is_mileage' => false,
                'annual_limit_sen' => 0,
                'requires_receipt' => true,
            ],
            [
                'code' => 'LODGING',
                'name_ms' => 'Penginapan / Hotel',
                'name_en' => 'Accommodation / Lodging',
                'is_mileage' => false,
                'annual_limit_sen' => 0,
                'requires_receipt' => true,
            ],
            [
                'code' => 'MEDICAL',
                'name_ms' => 'Tuntutan Perubatan',
                'name_en' => 'Medical Claim',
                'is_mileage' => false,
                'annual_limit_sen' => 150000,
                'requires_receipt' => true,
            ],
            [
                'code' => 'OTHER',
                'name_ms' => 'Lain-lain',
                'name_en' => 'Others',
                'is_mileage' => false,
                'annual_limit_sen' => 0,
                'requires_receipt' => false,
            ],
        ];

        $this->withoutBranchScoping(function () use ($branch, $claimTypes): void {
            foreach ($claimTypes as $claimType) {
                ClaimType::query()
                    ->withoutGlobalScope('branch')
                    ->updateOrCreate(
                        ['branch_id' => $branch->getKey(), 'code' => $claimType['code']],
                        array_merge($claimType, [
                            'branch_id' => $branch->getKey(),
                            'is_active' => true,
                        ]),
                    );
            }
        });
    }

    /**
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    private function withoutBranchScoping(Closure $callback): mixed
    {
        $previousTenant = Filament::getTenant();

        try {
            Filament::setTenant(null, isQuiet: true);

            return app(BranchContext::class)->withoutTenancy($callback);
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
            'ViewAny:AttendanceLog', 'View:AttendanceLog', 'Create:AttendanceLog', 'Delete:AttendanceLog',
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
