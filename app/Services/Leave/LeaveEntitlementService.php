<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Enums\EmploymentStatus;
use App\Models\Branch;
use App\Models\Employment;
use App\Models\LeaveBalanceAdjustment;
use App\Models\LeaveEntitlement;
use App\Models\LeavePolicy;
use App\Models\LeaveType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class LeaveEntitlementService
{
    public function ensureYearEntitlements(Employment $employment, int $year): void
    {
        $employment->loadMissing(['employee', 'employmentType']);

        /** @var list<LeaveType> $leaveTypes */
        $leaveTypes = LeaveType::query()
            ->withoutGlobalScope('branch')
            ->where('branch_id', $employment->branch_id)
            ->where('is_active', true)
            ->get()
            ->all();

        $yearEnd = CarbonImmutable::createFromDate($year, 12, 31);
        $serviceYears = $employment->joined_at->lt($yearEnd)
            ? (int) $employment->joined_at->diffInYears($yearEnd)
            : 0;

        $employeeGender = $employment->employee->gender?->value;

        /** @var Collection<int, LeaveEntitlement> $existingByType */
        $existingByType = LeaveEntitlement::query()
            ->withoutGlobalScope('branch')
            ->where('employment_id', $employment->getKey())
            ->where('year', $year)
            ->get()
            ->keyBy('leave_type_id');

        /** @var Collection<int, Collection<int, LeavePolicy>> $policiesByType */
        $policiesByType = LeavePolicy::query()
            ->withoutGlobalScope('branch')
            ->where('branch_id', $employment->branch_id)
            ->where('is_active', true)
            ->where('min_service_years', '<=', $serviceYears)
            ->where(function ($query) use ($serviceYears): void {
                $query->whereNull('max_service_years')
                    ->orWhere('max_service_years', '>=', $serviceYears);
            })
            ->where(function ($query) use ($employment): void {
                $query->whereNull('employment_type_id')
                    ->orWhere('employment_type_id', $employment->employment_type_id);
            })
            ->get()
            ->groupBy('leave_type_id');

        foreach ($leaveTypes as $leaveType) {
            if ($leaveType->gender_restriction !== null && $leaveType->gender_restriction !== $employeeGender) {
                continue;
            }

            $entitledDays = $this->resolveEntitledDaysFromPolicies(
                $employment,
                $leaveType,
                $year,
                $policiesByType->get($leaveType->getKey(), collect()),
            );

            /** @var LeaveEntitlement|null $existing */
            $existing = $existingByType->get($leaveType->getKey());

            if ($existing === null) {
                LeaveEntitlement::query()->create([
                    'branch_id' => $employment->branch_id,
                    'employment_id' => $employment->getKey(),
                    'leave_type_id' => $leaveType->getKey(),
                    'year' => $year,
                    'entitled_days' => $entitledDays,
                    'is_assigned' => $entitledDays > 0 || ! $leaveType->is_paid,
                ]);
            } elseif (! $existing->is_assigned && abs($existing->entitled_days - $entitledDays) > 0.01 && $existing->used_days === 0.0 && $existing->pending_days === 0.0) {
                $existing->update(['entitled_days' => $entitledDays]);
            }
        }
    }

    public function resolveEntitledDays(Employment $employment, LeaveType $leaveType, int $year, int $serviceYears): float
    {
        $policies = LeavePolicy::query()
            ->withoutGlobalScope('branch')
            ->where('branch_id', $employment->branch_id)
            ->where('leave_type_id', $leaveType->getKey())
            ->where('is_active', true)
            ->where('min_service_years', '<=', $serviceYears)
            ->where(function ($query) use ($serviceYears): void {
                $query->whereNull('max_service_years')
                    ->orWhere('max_service_years', '>=', $serviceYears);
            })
            ->where(function ($query) use ($employment): void {
                $query->whereNull('employment_type_id')
                    ->orWhere('employment_type_id', $employment->employment_type_id);
            })
            ->get();

        return $this->resolveEntitledDaysFromPolicies($employment, $leaveType, $year, $policies);
    }

    /**
     * @param  Collection<int, LeavePolicy>  $policies
     */
    protected function resolveEntitledDaysFromPolicies(
        Employment $employment,
        LeaveType $leaveType,
        int $year,
        Collection $policies,
    ): float {
        $matchedPolicy = null;
        foreach ($policies as $policy) {
            if ($policy->employment_type_id === $employment->employment_type_id) {
                $matchedPolicy = $policy;
                break;
            }
            if ($matchedPolicy === null) {
                $matchedPolicy = $policy;
            }
        }

        if ($matchedPolicy === null) {
            return (float) $leaveType->default_days;
        }

        $days = (float) $matchedPolicy->annual_days;

        if ($matchedPolicy->prorate_new_joiner && $employment->joined_at->year === $year && $days > 0) {
            $remainingMonths = max(1, 13 - $employment->joined_at->month);
            $prorated = ($days * $remainingMonths) / 12;

            return round($prorated * 2) / 2;
        }

        return $days;
    }

    public function adjustBalance(
        LeaveEntitlement $entitlement,
        float $delta,
        string $reason,
        User $actor,
    ): LeaveEntitlement {
        return DB::transaction(function () use ($entitlement, $delta, $reason, $actor): LeaveEntitlement {
            /** @var LeaveEntitlement $locked */
            $locked = LeaveEntitlement::query()
                ->withoutGlobalScope('branch')
                ->lockForUpdate()
                ->findOrFail($entitlement->getKey());

            $locked->adjusted_days = round($locked->adjusted_days + $delta, 1);
            if ($delta > 0) {
                $locked->is_assigned = true;
            }
            $locked->updated_by = $actor->getKey();
            $locked->save();

            LeaveBalanceAdjustment::query()->create([
                'branch_id' => $locked->branch_id,
                'leave_entitlement_id' => $locked->getKey(),
                'adjusted_days' => $delta,
                'reason' => $reason,
                'adjusted_by' => $actor->getKey(),
            ]);

            return $locked->refresh();
        });
    }

    /**
     * Return entitlements visible for employee self-service leave applications:
     * Annual Leave (AL) by default, plus any other leave type explicitly assigned by admin.
     *
     * @return Collection<int, LeaveEntitlement>
     */
    public function getVisibleEntitlementsForApplication(Employment $employment, int $year): Collection
    {
        $employment->loadMissing('employee');
        $employeeGender = $employment->employee->gender?->value;

        $fetchYearEntitlements = fn (): Collection => LeaveEntitlement::query()
            ->withoutGlobalScope('branch')
            ->with('leaveType')
            ->where('employment_id', $employment->getKey())
            ->where('year', $year)
            ->orderBy('leave_type_id')
            ->get();

        $allEntitlements = $fetchYearEntitlements();
        $hasAnnual = $allEntitlements->contains(
            fn (LeaveEntitlement $entitlement): bool => $entitlement->leaveType->code === 'AL',
        );

        if (! $hasAnnual) {
            $this->ensureYearEntitlements($employment, $year);
            $allEntitlements = $fetchYearEntitlements();
        }

        return $allEntitlements
            ->filter(function (LeaveEntitlement $entitlement) use ($employeeGender): bool {
                $type = $entitlement->leaveType;
                if (! $type->is_active) {
                    return false;
                }

                if ($type->gender_restriction !== null && $type->gender_restriction !== $employeeGender) {
                    return false;
                }

                return $entitlement->is_assigned || $type->code === 'AL';
            })
            ->sortBy(fn (LeaveEntitlement $entitlement): array => [
                $entitlement->leaveType->code === 'AL' ? 0 : 1,
                $entitlement->leave_type_id,
            ])
            ->values();
    }

    /**
     * Format the remaining leave balance label and badge color for application forms.
     *
     * @return array{text: string, color: string}
     */
    public function formatBalancePreview(LeaveEntitlement $entitlement, ?float $requestedDays = null): array
    {
        $entitlement->loadMissing('leaveType');
        $available = $entitlement->available_days;
        $total = $entitlement->entitled_days + $entitlement->carried_forward_days + $entitlement->adjusted_days;
        $hasFixedQuota = $entitlement->leaveType->is_paid || $entitlement->entitled_days > 0;

        if (! $hasFixedQuota && $total <= 0) {
            return [
                'text' => $requestedDays !== null && $requestedDays > 0
                    ? __('hrppn.resources.leave_application.fields.days_count').': '.number_format($requestedDays, 1).' '.__('hrppn.dashboard.days_unit')
                    : __('hrppn.resources.my_leave.unpaid_no_quota'),
                'color' => 'gray',
            ];
        }

        if ($requestedDays !== null && $requestedDays > 0) {
            if ($available < $requestedDays) {
                return [
                    'text' => __('hrppn.resources.my_leave.balance_insufficient', [
                        'available' => number_format($available, 1),
                        'days' => number_format($requestedDays, 1),
                    ]),
                    'color' => 'danger',
                ];
            }

            return [
                'text' => __('hrppn.resources.my_leave.balance_after_apply', [
                    'available' => number_format($available, 1),
                    'days' => number_format($requestedDays, 1),
                    'after' => number_format(round($available - $requestedDays, 1), 1),
                ]),
                'color' => 'success',
            ];
        }

        return [
            'text' => __('hrppn.resources.my_leave.balance_summary', [
                'available' => number_format($available, 1),
                'total' => number_format($total, 1),
            ]),
            'color' => $available > 0 ? 'success' : 'danger',
        ];
    }

    public function carryForwardYearEnd(Branch $branch, int $fromYear, int $toYear): int
    {
        return DB::transaction(function () use ($branch, $fromYear, $toYear): int {
            /** @var list<Employment> $employments */
            $employments = Employment::query()
                ->withoutGlobalScope('branch')
                ->where('branch_id', $branch->getKey())
                ->where('is_archived', false)
                ->where('status', EmploymentStatus::Active->value)
                ->get()
                ->all();

            $updatedCount = 0;

            foreach ($employments as $employment) {
                $this->ensureYearEntitlements($employment, $toYear);

                /** @var list<LeaveEntitlement> $previousEntitlements */
                $previousEntitlements = LeaveEntitlement::query()
                    ->withoutGlobalScope('branch')
                    ->with('leaveType')
                    ->where('employment_id', $employment->getKey())
                    ->where('year', $fromYear)
                    ->get()
                    ->all();

                foreach ($previousEntitlements as $prev) {
                    $type = $prev->leaveType;
                    if (! $type->allow_carry_forward || $type->max_carry_forward_days <= 0) {
                        continue;
                    }

                    $carryDays = max(0.0, min($prev->available_days, (float) $type->max_carry_forward_days));
                    $carryDays = round($carryDays * 2) / 2;

                    if ($carryDays <= 0) {
                        continue;
                    }

                    /** @var LeaveEntitlement|null $nextEntitlement */
                    $nextEntitlement = LeaveEntitlement::query()
                        ->withoutGlobalScope('branch')
                        ->where('employment_id', $employment->getKey())
                        ->where('leave_type_id', $type->getKey())
                        ->where('year', $toYear)
                        ->first();

                    if ($nextEntitlement !== null) {
                        $nextEntitlement->update([
                            'carried_forward_days' => $carryDays,
                            'is_assigned' => $nextEntitlement->is_assigned || $prev->is_assigned || $type->code === 'AL',
                        ]);
                        $updatedCount++;
                    }
                }
            }

            return $updatedCount;
        });
    }
}
