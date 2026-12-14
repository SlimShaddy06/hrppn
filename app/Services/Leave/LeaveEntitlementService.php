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

        foreach ($leaveTypes as $leaveType) {
            if ($leaveType->gender_restriction !== null && $leaveType->gender_restriction !== $employeeGender) {
                continue;
            }

            $entitledDays = $this->resolveEntitledDays($employment, $leaveType, $year, $serviceYears);

            /** @var LeaveEntitlement|null $existing */
            $existing = LeaveEntitlement::query()
                ->withoutGlobalScope('branch')
                ->where('employment_id', $employment->getKey())
                ->where('leave_type_id', $leaveType->getKey())
                ->where('year', $year)
                ->first();

            if ($existing === null) {
                LeaveEntitlement::query()->create([
                    'branch_id' => $employment->branch_id,
                    'employment_id' => $employment->getKey(),
                    'leave_type_id' => $leaveType->getKey(),
                    'year' => $year,
                    'entitled_days' => $entitledDays,
                ]);
            } elseif (abs($existing->entitled_days - $entitledDays) > 0.01 && $existing->used_days === 0.0 && $existing->pending_days === 0.0) {
                $existing->update(['entitled_days' => $entitledDays]);
            }
        }
    }

    public function resolveEntitledDays(Employment $employment, LeaveType $leaveType, int $year, int $serviceYears): float
    {
        /** @var list<LeavePolicy> $policies */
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
            ->get()
            ->all();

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
                        $nextEntitlement->update(['carried_forward_days' => $carryDays]);
                        $updatedCount++;
                    }
                }
            }

            return $updatedCount;
        });
    }
}
