<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Models\Employee;
use App\Models\Employment;
use Carbon\CarbonInterface;

class EpfCalculator
{
    public function __construct(
        protected StatutoryLookupService $lookup,
    ) {}

    /**
     * @return array{employee_sen: int, employer_sen: int}
     */
    public function calculate(Employment $employment, int $epfWageSen, CarbonInterface $periodEnd): array
    {
        if ($epfWageSen <= 0 || ! ($employment->employmentType->is_epf_eligible ?? false)) {
            return ['employee_sen' => 0, 'employer_sen' => 0];
        }

        /** @var Employee $employee */
        $employee = $employment->employee;
        $age = $employee->date_of_birth !== null
            ? (int) $employee->date_of_birth->diffInYears($periodEnd)
            : 30;

        $category = $age >= 60 ? 'above_60' : 'standard';
        $row = $this->lookup->findRow('EPF', $category, $epfWageSen, $periodEnd);

        if ($row === null) {
            return ['employee_sen' => 0, 'employer_sen' => 0];
        }

        $employeeBps = (int) ($row->employee_rate_bps ?? 0);
        if ($employee->epf_employee_rate !== null) {
            $customBps = (int) round($employee->epf_employee_rate * 100);
            if ($customBps > $employeeBps) {
                $employeeBps = $customBps;
            }
        }

        $employerBps = (int) ($row->employer_rate_bps ?? 0);

        $employeeSen = $row->employee_fixed_sen !== null && $employeeBps === (int) ($row->employee_rate_bps ?? 0)
            ? $row->employee_fixed_sen
            : $this->roundUpToRinggit((int) round(($epfWageSen * $employeeBps) / 10000));

        $employerSen = $row->employer_fixed_sen !== null
            ? $row->employer_fixed_sen
            : $this->roundUpToRinggit((int) round(($epfWageSen * $employerBps) / 10000));

        return [
            'employee_sen' => max(0, $employeeSen),
            'employer_sen' => max(0, $employerSen),
        ];
    }

    protected function roundUpToRinggit(int $sen): int
    {
        if ($sen <= 0) {
            return 0;
        }

        return (int) (ceil($sen / 100) * 100);
    }
}
