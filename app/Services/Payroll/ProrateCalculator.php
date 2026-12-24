<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Enums\ProrateMethod;
use App\Models\Employment;
use App\Services\Leave\LeaveDayCalculator;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class ProrateCalculator
{
    public function __construct(
        protected LeaveDayCalculator $leaveDayCalculator,
        protected SettingsService $settings,
    ) {}

    /**
     * Compute pro-rated basic salary in integer sen for mid-month joiners or leavers.
     *
     * @return array{amount_sen: int, ratio: float, is_prorated: bool, active_units: int, total_units: int}
     */
    public function calculate(
        Employment $employment,
        CarbonInterface $periodStart,
        CarbonInterface $periodEnd,
        ?ProrateMethod $methodOverride = null,
        ?int $basicSalaryOverrideSen = null,
    ): array {
        $basicSen = $basicSalaryOverrideSen ?? (int) $employment->current_basic_salary_sen;
        $start = CarbonImmutable::instance($periodStart)->startOfDay();
        $end = CarbonImmutable::instance($periodEnd)->startOfDay();

        $effectiveStart = $employment->joined_at->gt($start)
            ? CarbonImmutable::instance($employment->joined_at)->startOfDay()
            : $start;

        $effectiveEnd = $employment->terminated_at !== null && $employment->terminated_at->lt($end)
            ? CarbonImmutable::instance($employment->terminated_at)->startOfDay()
            : $end;

        if ($effectiveEnd->lt($effectiveStart)) {
            return [
                'amount_sen' => 0,
                'ratio' => 0.0,
                'is_prorated' => true,
                'active_units' => 0,
                'total_units' => 1,
            ];
        }

        if ($effectiveStart->isSameDay($start) && $effectiveEnd->isSameDay($end)) {
            return [
                'amount_sen' => $basicSen,
                'ratio' => 1.0,
                'is_prorated' => false,
                'active_units' => 1,
                'total_units' => 1,
            ];
        }

        $method = $methodOverride ?? $this->resolveMethod($employment->branch_id);

        if ($method === ProrateMethod::WorkingDays) {
            $employment->loadMissing('branch');
            $totalUnits = max(1, $this->leaveDayCalculator->countWorkingDays($employment->branch, $start, $end));
            $activeUnits = $this->leaveDayCalculator->countWorkingDays($employment->branch, $effectiveStart, $effectiveEnd);
        } elseif ($method === ProrateMethod::Fixed26) {
            $totalUnits = 26;
            $employment->loadMissing('branch');
            $activeUnits = min(26, $this->leaveDayCalculator->countWorkingDays($employment->branch, $effectiveStart, $effectiveEnd));
        } else {
            $totalUnits = $start->daysInMonth;
            $activeUnits = (int) $effectiveStart->diffInDays($effectiveEnd) + 1;
        }

        $ratio = min(1.0, max(0.0, $activeUnits / max(1, $totalUnits)));
        $amountSen = (int) round($basicSen * $ratio);

        return [
            'amount_sen' => max(0, $amountSen),
            'ratio' => round($ratio, 4),
            'is_prorated' => true,
            'active_units' => $activeUnits,
            'total_units' => $totalUnits,
        ];
    }

    public function resolveMethod(int $branchId): ProrateMethod
    {
        $configured = (string) $this->settings->get('payroll', 'prorate_method', ProrateMethod::CalendarDays->value, $branchId);

        return ProrateMethod::tryFrom($configured) ?? ProrateMethod::CalendarDays;
    }
}
