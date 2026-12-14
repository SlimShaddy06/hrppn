<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\EmploymentStatus;
use App\Models\Branch;
use App\Models\Employment;
use App\Models\LeaveApplication;
use App\Models\LeaveEntitlement;
use App\Models\LeavePolicy;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\Leave\LeaveApplicationService;
use App\Support\BranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

class LeaveSeeder extends Seeder
{
    public function run(): void
    {
        $applicationService = app(LeaveApplicationService::class);
        $year = (int) now()->year;
        $yearEnd = CarbonImmutable::createFromDate($year, 12, 31);
        $now = now()->toDateTimeString();

        $branches = Branch::query()->where('is_active', true)->get();

        foreach ($branches as $branch) {
            app(BranchContext::class)->setBranch($branch);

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

            foreach ($types as $typeData) {
                LeaveType::query()->updateOrCreate(
                    ['branch_id' => $branch->getKey(), 'code' => $typeData['code']],
                    array_merge($typeData, ['is_active' => true]),
                );
            }

            /** @var LeaveType $annual */
            $annual = LeaveType::query()->where('code', 'AL')->firstOrFail();

            // Service-year tiers (Employment Act 1955 enhanced defaults)
            LeavePolicy::query()->updateOrCreate(
                ['branch_id' => $branch->getKey(), 'leave_type_id' => $annual->getKey(), 'employment_type_id' => null, 'min_service_years' => 0],
                ['max_service_years' => 1, 'annual_days' => 14.0, 'prorate_new_joiner' => false, 'is_active' => true],
            );
            LeavePolicy::query()->updateOrCreate(
                ['branch_id' => $branch->getKey(), 'leave_type_id' => $annual->getKey(), 'employment_type_id' => null, 'min_service_years' => 2],
                ['max_service_years' => 4, 'annual_days' => 16.0, 'prorate_new_joiner' => false, 'is_active' => true],
            );
            LeavePolicy::query()->updateOrCreate(
                ['branch_id' => $branch->getKey(), 'leave_type_id' => $annual->getKey(), 'employment_type_id' => null, 'min_service_years' => 5],
                ['max_service_years' => null, 'annual_days' => 20.0, 'prorate_new_joiner' => false, 'is_active' => true],
            );

            /** @var array<string, array{entitled_days: int, used_days: int}> $ppnQuotas */
            $ppnQuotas = [];
            if ($branch->code === 'PPN') {
                /** @var list<array{staff_no: string, entitled_days: int, used_days: int}> $ppnRows */
                $ppnRows = require database_path('seeders/data/ppn_staff.php');
                foreach ($ppnRows as $row) {
                    $ppnQuotas[$row['staff_no']] = [
                        'entitled_days' => (int) $row['entitled_days'],
                        'used_days' => (int) $row['used_days'],
                    ];
                }
            }

            $employments = Employment::query()
                ->with('employee')
                ->where('is_archived', false)
                ->where('status', EmploymentStatus::Active->value)
                ->get();

            /** @var Collection<int, LeaveType> $branchLeaveTypes */
            $branchLeaveTypes = LeaveType::query()
                ->withoutGlobalScope('branch')
                ->where('branch_id', $branch->getKey())
                ->where('is_active', true)
                ->get();

            /** @var Collection<int, Collection<int, LeavePolicy>> $policiesByType */
            $policiesByType = LeavePolicy::query()
                ->withoutGlobalScope('branch')
                ->where('branch_id', $branch->getKey())
                ->where('is_active', true)
                ->get()
                ->groupBy('leave_type_id');

            /** @var list<array<string, mixed>> $upsertRows */
            $upsertRows = [];

            foreach ($employments as $employment) {
                $serviceYears = $employment->joined_at->lt($yearEnd)
                    ? (int) $employment->joined_at->diffInYears($yearEnd)
                    : 0;
                $employeeGender = $employment->employee->gender?->value;

                foreach ($branchLeaveTypes as $leaveType) {
                    if ($leaveType->gender_restriction !== null && $leaveType->gender_restriction !== $employeeGender) {
                        continue;
                    }

                    $entitledDays = $this->resolvePolicyDays(
                        employment: $employment,
                        leaveType: $leaveType,
                        policies: $policiesByType->get($leaveType->getKey(), collect()),
                        year: $year,
                        serviceYears: $serviceYears,
                    );
                    $usedDays = 0.0;

                    if ($leaveType->code === 'AL' && isset($ppnQuotas[$employment->staff_no])) {
                        $quota = $ppnQuotas[$employment->staff_no];
                        $entitledDays = (float) $quota['entitled_days'];
                        $usedDays = (float) $quota['used_days'];
                    }

                    $upsertRows[] = [
                        'branch_id' => $branch->getKey(),
                        'employment_id' => $employment->getKey(),
                        'leave_type_id' => $leaveType->getKey(),
                        'year' => $year,
                        'entitled_days' => $entitledDays,
                        'carried_forward_days' => 0.0,
                        'adjusted_days' => 0.0,
                        'used_days' => $usedDays,
                        'pending_days' => 0.0,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }

            $updateColumns = $branch->code === 'PPN'
                ? ['entitled_days', 'used_days', 'pending_days', 'updated_at']
                : ['entitled_days', 'updated_at'];

            foreach (array_chunk($upsertRows, 500) as $chunk) {
                LeaveEntitlement::query()->upsert(
                    $chunk,
                    ['employment_id', 'leave_type_id', 'year'],
                    $updateColumns,
                );
            }

            if ($branch->code === 'PPN') {
                continue;
            }

            // Seed one sample approved annual leave for PPK demo staff (prioritizing staf.bst@ppn.test)
            $staffUserId = User::query()->where('email', 'staf.bst@ppn.test')->value('id');
            $sampleEmployment = ($staffUserId !== null
                ? $employments->first(fn (Employment $emp): bool => $emp->employee->user_id === $staffUserId)
                : null)
                ?? $employments->first(fn (Employment $emp): bool => $emp->employee->user_id !== null)
                ?? $employments->first();

            if ($sampleEmployment !== null && ! LeaveApplication::query()->exists()) {
                $sampleDate = CarbonImmutable::now('Asia/Kuala_Lumpur')->next(CarbonImmutable::MONDAY);
                $reviewer = $branch->users()->first() ?? User::query()->first();

                $app = $applicationService->submit(
                    employment: $sampleEmployment,
                    leaveTypeId: $annual->getKey(),
                    startDate: $sampleDate,
                    endDate: $sampleDate,
                    reason: 'Urusan keluarga (Contoh Cuti Tahunan)',
                );

                if ($reviewer !== null) {
                    $applicationService->approve($app, $reviewer, 'Diluluskan untuk rekod demo.');
                }
            }
        }

        app(BranchContext::class)->clear();
    }

    /**
     * @param  Collection<int, LeavePolicy>  $policies
     */
    private function resolvePolicyDays(
        Employment $employment,
        LeaveType $leaveType,
        Collection $policies,
        int $year,
        int $serviceYears,
    ): float {
        $eligible = $policies->filter(function (LeavePolicy $policy) use ($employment, $serviceYears): bool {
            if ($policy->min_service_years > $serviceYears) {
                return false;
            }
            if ($policy->max_service_years !== null && $policy->max_service_years < $serviceYears) {
                return false;
            }

            return $policy->employment_type_id === null
                || $policy->employment_type_id === $employment->employment_type_id;
        });

        /** @var LeavePolicy|null $matchedPolicy */
        $matchedPolicy = $eligible->first(
            fn (LeavePolicy $policy): bool => $policy->employment_type_id === $employment->employment_type_id
        ) ?? $eligible->first();

        if ($matchedPolicy === null) {
            return (float) $leaveType->default_days;
        }

        $days = (float) $matchedPolicy->annual_days;

        if ($matchedPolicy->prorate_new_joiner && $employment->joined_at->year === $year && $days > 0) {
            $remainingMonths = max(1, 13 - $employment->joined_at->month);

            return round((($days * $remainingMonths) / 12) * 2) / 2;
        }

        return $days;
    }
}
