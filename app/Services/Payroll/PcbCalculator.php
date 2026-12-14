<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Enums\PcbCategory;
use App\Models\Employee;
use App\Models\Employment;

class PcbCalculator
{
    /**
     * Compute monthly PCB / MTD in integer sen using annualized progressive tax brackets.
     */
    public function calculate(
        Employment $employment,
        int $taxableMonthlySen,
        int $epfEmployeeMonthlySen,
        int $zakatMonthlySen,
        int $tp1AnnualReliefSen = 0,
    ): int {
        if ($taxableMonthlySen <= 0) {
            return 0;
        }

        /** @var Employee $employee */
        $employee = $employment->employee;

        $annualGrossSen = $taxableMonthlySen * 12;
        $annualEpfReliefSen = min($epfEmployeeMonthlySen * 12, 400000); // RM 4,000 cap
        $personalReliefSen = 900000; // RM 9,000
        $spouseReliefSen = $employee->pcb_category === PcbCategory::MarriedSpouseNotWorking ? 400000 : 0;

        $childReliefSen = 0;
        foreach ($employee->children as $child) {
            if ($child->is_studying_tertiary || $child->is_disabled) {
                $childReliefSen += 800000; // RM 8,000
            } else {
                $childReliefSen += 200000; // RM 2,000
            }
        }

        $chargeableAnnualSen = max(
            0,
            $annualGrossSen - $annualEpfReliefSen - $personalReliefSen - $spouseReliefSen - $childReliefSen - max(0, $tp1AnnualReliefSen),
        );

        if ($chargeableAnnualSen <= 500000) {
            return 0;
        }

        $annualTaxSen = $this->computeProgressiveTaxSen($chargeableAnnualSen);

        // RM 400 individual rebate when chargeable income <= RM 35,000
        if ($chargeableAnnualSen <= 3500000) {
            $annualTaxSen = max(0, $annualTaxSen - 40000);
        }

        $monthlyTaxSen = (int) round($annualTaxSen / 12);
        $monthlyNetPcbSen = max(0, $monthlyTaxSen - $zakatMonthlySen);

        // Round down to nearest 5 sen (Malaysian PCB convention)
        return (int) (floor($monthlyNetPcbSen / 5) * 5);
    }

    protected function computeProgressiveTaxSen(int $chargeableSen): int
    {
        // Brackets in [upperLimitSen|null, rateBps] (2024+ Malaysian resident tax scale)
        $brackets = [
            [500000, 0],
            [2000000, 100],
            [3500000, 300],
            [5000000, 600],
            [7000000, 1100],
            [10000000, 1900],
            [40000000, 2500],
            [60000000, 2600],
            [200000000, 2800],
            [null, 3000],
        ];

        $previousLimit = 0;
        $taxSen = 0;

        foreach ($brackets as [$limit, $rateBps]) {
            if ($chargeableSen <= $previousLimit) {
                break;
            }

            $upper = $limit ?? $chargeableSen;
            $taxableSlice = min($chargeableSen, $upper) - $previousLimit;

            if ($taxableSlice > 0 && $rateBps > 0) {
                $taxSen += (int) round(($taxableSlice * $rateBps) / 10000);
            }

            $previousLimit = $upper;
        }

        return $taxSen;
    }
}
