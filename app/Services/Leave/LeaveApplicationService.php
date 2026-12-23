<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Enums\HalfDayPeriod;
use App\Enums\LeaveStatus;
use App\Models\Employment;
use App\Models\LeaveApplication;
use App\Models\LeaveEntitlement;
use App\Models\LeaveType;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use LogicException;

class LeaveApplicationService
{
    public function __construct(
        protected LeaveDayCalculator $dayCalculator,
        protected LeaveEntitlementService $entitlementService,
    ) {}

    public function submit(
        Employment $employment,
        int $leaveTypeId,
        CarbonInterface $startDate,
        CarbonInterface $endDate,
        string $reason,
        bool $isHalfDay = false,
        ?HalfDayPeriod $halfDayPeriod = null,
        ?string $supportingDocumentPath = null,
        string $supportingDocumentDisk = 'private',
        bool $skipDocumentRequirement = false,
    ): LeaveApplication {
        if ($employment->is_archived) {
            throw new LogicException(__('hrppn.errors.archived_employment_readonly'));
        }

        if ($endDate->lt($startDate)) {
            throw new LogicException(__('hrppn.errors.leave_invalid_dates'));
        }

        $employment->loadMissing(['branch', 'employee']);

        /** @var LeaveType $leaveType */
        $leaveType = LeaveType::query()
            ->withoutGlobalScope('branch')
            ->where('branch_id', $employment->branch_id)
            ->findOrFail($leaveTypeId);

        if ($leaveType->gender_restriction !== null && $employment->employee->gender?->value !== $leaveType->gender_restriction) {
            throw new LogicException(__('hrppn.errors.leave_gender_not_eligible'));
        }

        if (! $skipDocumentRequirement && $leaveType->requires_document && ($supportingDocumentPath === null || $supportingDocumentPath === '')) {
            throw new LogicException(__('hrppn.errors.leave_document_required'));
        }

        if ($isHalfDay && (! $leaveType->allow_half_day || ! $startDate->isSameDay($endDate))) {
            throw new LogicException(__('hrppn.errors.leave_half_day_not_allowed'));
        }

        $daysCount = $this->dayCalculator->calculateDays(
            $employment->branch,
            $leaveType,
            $startDate,
            $endDate,
            $isHalfDay,
        );

        if ($daysCount <= 0) {
            throw new LogicException(__('hrppn.errors.leave_zero_working_days'));
        }

        $hasOverlap = LeaveApplication::query()
            ->withoutGlobalScope('branch')
            ->where('employment_id', $employment->getKey())
            ->whereIn('status', [LeaveStatus::Pending->value, LeaveStatus::Approved->value])
            ->whereDate('start_date', '<=', $endDate->toDateString())
            ->whereDate('end_date', '>=', $startDate->toDateString())
            ->exists();

        if ($hasOverlap) {
            throw new LogicException(__('hrppn.errors.leave_overlapping_dates'));
        }

        $year = $startDate->year;
        $this->entitlementService->ensureYearEntitlements($employment, $year);

        return DB::transaction(function () use (
            $employment,
            $leaveType,
            $year,
            $startDate,
            $endDate,
            $isHalfDay,
            $halfDayPeriod,
            $daysCount,
            $reason,
            $supportingDocumentPath,
            $supportingDocumentDisk,
        ): LeaveApplication {
            /** @var LeaveEntitlement|null $entitlement */
            $entitlement = LeaveEntitlement::query()
                ->withoutGlobalScope('branch')
                ->where('employment_id', $employment->getKey())
                ->where('leave_type_id', $leaveType->getKey())
                ->where('year', $year)
                ->lockForUpdate()
                ->first();

            $hasFixedQuota = $leaveType->is_paid || ($entitlement !== null && $entitlement->entitled_days > 0);

            if ($entitlement !== null && $hasFixedQuota && $entitlement->available_days < $daysCount) {
                throw new LogicException(__('hrppn.errors.leave_insufficient_balance'));
            }

            if ($entitlement !== null) {
                $entitlement->pending_days = round($entitlement->pending_days + $daysCount, 1);
                $entitlement->save();
            }

            return LeaveApplication::query()->create([
                'branch_id' => $employment->branch_id,
                'employment_id' => $employment->getKey(),
                'employee_id' => $employment->employee_id,
                'leave_type_id' => $leaveType->getKey(),
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
                'is_half_day' => $isHalfDay,
                'half_day_period' => $isHalfDay ? ($halfDayPeriod ?? HalfDayPeriod::Morning)->value : null,
                'days_count' => $daysCount,
                'reason' => $reason,
                'supporting_document_path' => $supportingDocumentPath,
                'supporting_document_disk' => $supportingDocumentDisk,
                'status' => LeaveStatus::Pending,
                'applied_at' => now(),
            ]);
        });
    }

    public function approve(LeaveApplication $application, User $reviewer, ?string $notes = null): LeaveApplication
    {
        return DB::transaction(function () use ($application, $reviewer, $notes): LeaveApplication {
            /** @var LeaveApplication $locked */
            $locked = LeaveApplication::query()
                ->withoutGlobalScope('branch')
                ->lockForUpdate()
                ->findOrFail($application->getKey());

            if ($locked->status !== LeaveStatus::Pending) {
                throw new LogicException(__('hrppn.errors.leave_not_pending'));
            }

            /** @var LeaveEntitlement|null $entitlement */
            $entitlement = LeaveEntitlement::query()
                ->withoutGlobalScope('branch')
                ->where('employment_id', $locked->employment_id)
                ->where('leave_type_id', $locked->leave_type_id)
                ->where('year', $locked->start_date->year)
                ->lockForUpdate()
                ->first();

            if ($entitlement !== null) {
                $entitlement->pending_days = max(0.0, round($entitlement->pending_days - $locked->days_count, 1));
                $entitlement->used_days = round($entitlement->used_days + $locked->days_count, 1);
                $entitlement->save();
            }

            $locked->update([
                'status' => LeaveStatus::Approved,
                'reviewed_by' => $reviewer->getKey(),
                'reviewed_at' => now(),
                'decision_notes' => $notes,
            ]);

            return $locked->refresh();
        });
    }

    public function recordApprovedLeave(
        Employment $employment,
        int $leaveTypeId,
        CarbonInterface $startDate,
        CarbonInterface $endDate,
        string $reason,
        User $reviewer,
        bool $isHalfDay = false,
        ?HalfDayPeriod $halfDayPeriod = null,
    ): LeaveApplication {
        return DB::transaction(function () use (
            $employment,
            $leaveTypeId,
            $startDate,
            $endDate,
            $reason,
            $reviewer,
            $isHalfDay,
            $halfDayPeriod,
        ): LeaveApplication {
            $application = $this->submit(
                employment: $employment,
                leaveTypeId: $leaveTypeId,
                startDate: $startDate,
                endDate: $endDate,
                reason: $reason,
                isHalfDay: $isHalfDay,
                halfDayPeriod: $halfDayPeriod,
                skipDocumentRequirement: true,
            );

            return $this->approve($application, $reviewer, $reason);
        });
    }

    public function reject(LeaveApplication $application, User $reviewer, ?string $notes = null): LeaveApplication
    {
        return DB::transaction(function () use ($application, $reviewer, $notes): LeaveApplication {
            /** @var LeaveApplication $locked */
            $locked = LeaveApplication::query()
                ->withoutGlobalScope('branch')
                ->lockForUpdate()
                ->findOrFail($application->getKey());

            if ($locked->status !== LeaveStatus::Pending) {
                throw new LogicException(__('hrppn.errors.leave_not_pending'));
            }

            /** @var LeaveEntitlement|null $entitlement */
            $entitlement = LeaveEntitlement::query()
                ->withoutGlobalScope('branch')
                ->where('employment_id', $locked->employment_id)
                ->where('leave_type_id', $locked->leave_type_id)
                ->where('year', $locked->start_date->year)
                ->lockForUpdate()
                ->first();

            if ($entitlement !== null) {
                $entitlement->pending_days = max(0.0, round($entitlement->pending_days - $locked->days_count, 1));
                $entitlement->save();
            }

            $locked->update([
                'status' => LeaveStatus::Rejected,
                'reviewed_by' => $reviewer->getKey(),
                'reviewed_at' => now(),
                'decision_notes' => $notes,
            ]);

            return $locked->refresh();
        });
    }

    public function cancel(LeaveApplication $application, User $actor, ?string $notes = null): LeaveApplication
    {
        return DB::transaction(function () use ($application, $actor, $notes): LeaveApplication {
            /** @var LeaveApplication $locked */
            $locked = LeaveApplication::query()
                ->withoutGlobalScope('branch')
                ->lockForUpdate()
                ->findOrFail($application->getKey());

            if (! in_array($locked->status, [LeaveStatus::Pending, LeaveStatus::Approved], true)) {
                throw new LogicException(__('hrppn.errors.leave_cannot_cancel'));
            }

            /** @var LeaveEntitlement|null $entitlement */
            $entitlement = LeaveEntitlement::query()
                ->withoutGlobalScope('branch')
                ->where('employment_id', $locked->employment_id)
                ->where('leave_type_id', $locked->leave_type_id)
                ->where('year', $locked->start_date->year)
                ->lockForUpdate()
                ->first();

            if ($entitlement !== null) {
                if ($locked->status === LeaveStatus::Pending) {
                    $entitlement->pending_days = max(0.0, round($entitlement->pending_days - $locked->days_count, 1));
                } else {
                    $entitlement->used_days = max(0.0, round($entitlement->used_days - $locked->days_count, 1));
                }
                $entitlement->save();
            }

            $payload = [
                'status' => LeaveStatus::Cancelled,
                'updated_by' => $actor->getKey(),
            ];

            if ($notes !== null && trim($notes) !== '') {
                $payload['decision_notes'] = trim($notes);
                $payload['reviewed_by'] = $actor->getKey();
                $payload['reviewed_at'] = now();
            }

            $locked->update($payload);

            return $locked->refresh();
        });
    }
}
