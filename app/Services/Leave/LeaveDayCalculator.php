<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Models\Branch;
use App\Models\LeaveType;
use App\Models\PublicHoliday;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class LeaveDayCalculator
{
    /**
     * Count working days between two inclusive dates excluding branch rest days and public holidays.
     */
    public function countWorkingDays(Branch $branch, CarbonInterface $startDate, CarbonInterface $endDate): int
    {
        if ($endDate->lt($startDate)) {
            return 0;
        }

        $start = CarbonImmutable::instance($startDate)->startOfDay();
        $end = CarbonImmutable::instance($endDate)->startOfDay();

        $weekendDays = array_map(
            static fn (string $day): string => strtolower($day),
            $branch->weekend_days,
        );

        /** @var list<string> $holidayDates */
        $holidayDates = PublicHoliday::query()
            ->forBranch($branch->getKey())
            ->where('is_active', true)
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->pluck('date')
            ->map(static fn ($date): string => CarbonImmutable::parse($date)->toDateString())
            ->values()
            ->all();

        $holidayLookup = array_flip($holidayDates);
        $workingDays = 0;

        for ($cursor = $start; $cursor->lte($end); $cursor = $cursor->addDay()) {
            $dayName = strtolower($cursor->format('l'));
            if (in_array($dayName, $weekendDays, true)) {
                continue;
            }

            if (isset($holidayLookup[$cursor->toDateString()])) {
                continue;
            }

            $workingDays++;
        }

        return $workingDays;
    }

    public function calculateDays(
        Branch $branch,
        LeaveType $leaveType,
        CarbonInterface $startDate,
        CarbonInterface $endDate,
        bool $isHalfDay = false,
    ): float {
        $workingDays = $this->countWorkingDays($branch, $startDate, $endDate);

        if ($workingDays === 0) {
            return 0.0;
        }

        if ($isHalfDay) {
            if (! $leaveType->allow_half_day || ! $startDate->isSameDay($endDate) || $workingDays !== 1) {
                return 0.0;
            }

            return 0.5;
        }

        return (float) $workingDays;
    }
}
