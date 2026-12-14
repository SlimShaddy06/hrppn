<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Models\Employee;
use App\Models\Employment;
use Carbon\CarbonInterface;

class EisCalculator
{
    public function __construct(
        protected StatutoryLookupService $lookup,
    ) {}

    /**
     * @return array{employee_sen: int, employer_sen: int}
     */
    public function calculate(Employment $employment, int $eisWageSen, CarbonInterface $periodEnd): array
    {
        if ($eisWageSen <= 0 || ! ($employment->employmentType->is_eis_eligible ?? false)) {
            return ['employee_sen' => 0, 'employer_sen' => 0];
        }

        /** @var Employee $employee */
        $employee = $employment->employee;
        $age = $employee->date_of_birth !== null
            ? (int) $employee->date_of_birth->diffInYears($periodEnd)
            : 30;

        // Employees aged 60 and above are exempt from EIS
        if ($age >= 60) {
            return ['employee_sen' => 0, 'employer_sen' => 0];
        }

        $row = $this->lookup->findRow('EIS', 'standard', $eisWageSen, $periodEnd);

        if ($row === null) {
            return ['employee_sen' => 0, 'employer_sen' => 0];
        }

        return [
            'employee_sen' => (int) ($row->employee_fixed_sen ?? 0),
            'employer_sen' => (int) ($row->employer_fixed_sen ?? 0),
        ];
    }
}
