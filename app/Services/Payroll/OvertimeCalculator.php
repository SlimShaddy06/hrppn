<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Enums\OvertimeDayType;
use App\Models\Branch;
use App\Models\Employment;
use App\Models\PublicHoliday;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class OvertimeCalculator
{
    public function __construct(
        protected SettingsService $settings,
    ) {}

    public function detectDayType(Branch $branch, CarbonInterface $workDate): OvertimeDayType
    {
        $date = CarbonImmutable::instance($workDate)->toDateString();

        $isHoliday = PublicHoliday::query()
            ->forBranch($branch->getKey())
            ->where('is_active', true)
            ->whereDate('date', $date)
            ->exists();

        if ($isHoliday) {
            return OvertimeDayType::PublicHoliday;
        }

        $dayName = strtolower(CarbonImmutable::instance($workDate)->format('l'));
        $weekendDays = array_map(
            static fn (string $day): string => strtolower($day),
            $branch->weekend_days,
        );

        if (in_array($dayName, $weekendDays, true)) {
            return OvertimeDayType::RestDay;
        }

        return OvertimeDayType::Normal;
    }

    public function isEligible(Employment $employment): bool
    {
        $capSen = (int) $this->settings->get('payroll', 'ot_salary_cap_sen', 400000, $employment->branch_id);

        if ($capSen <= 0) {
            return true;
        }

        return $employment->current_basic_salary_sen <= $capSen;
    }

    /**
     * Compute overtime pay in integer sen following Employment Act 1955 ORP formula.
     *
     * @return array{hourly_rate_sen: int, multiplier_bps: int, amount_sen: int}
     */
    public function calculate(Employment $employment, OvertimeDayType $dayType, float $hours): array
    {
        if ($hours <= 0 || $employment->current_basic_salary_sen <= 0) {
            return [
                'hourly_rate_sen' => 0,
                'multiplier_bps' => $this->resolveMultiplierBps($dayType, $employment->branch_id),
                'amount_sen' => 0,
            ];
        }

        $workingHoursPerDay = max(1, (int) $this->settings->get('organization', 'working_hours_per_day', 8, $employment->branch_id));
        $hourlyRateExact = ($employment->current_basic_salary_sen / 26) / $workingHoursPerDay;
        $hourlyRateSen = (int) round($hourlyRateExact);

        $multiplierBps = $this->resolveMultiplierBps($dayType, $employment->branch_id);
        $amountSen = (int) round($hourlyRateExact * ($multiplierBps / 100) * $hours);

        return [
            'hourly_rate_sen' => $hourlyRateSen,
            'multiplier_bps' => $multiplierBps,
            'amount_sen' => max(0, $amountSen),
        ];
    }

    public function resolveMultiplierBps(OvertimeDayType $dayType, int $branchId): int
    {
        $settingKey = match ($dayType) {
            OvertimeDayType::Normal => 'ot_rate_normal',
            OvertimeDayType::RestDay => 'ot_rate_rest_day',
            OvertimeDayType::PublicHoliday => 'ot_rate_public_holiday',
        };

        $rate = (float) $this->settings->get('payroll', $settingKey, $dayType->defaultMultiplier(), $branchId);

        return (int) round($rate * 100);
    }
}
