<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Models\Employee;
use App\Models\Employment;
use Carbon\CarbonInterface;

class SocsoCalculator
{
    public function __construct(
        protected StatutoryLookupService $lookup,
    ) {}

    /**
     * @return array{employee_sen: int, employer_sen: int}
     */
    public function calculate(Employment $employment, int $socsoWageSen, CarbonInterface $periodEnd): array
    {
        if ($socsoWageSen <= 0 || ! ($employment->employmentType->is_socso_eligible ?? false)) {
            return ['employee_sen' => 0, 'employer_sen' => 0];
        }

        /** @var Employee $employee */
        $employee = $employment->employee;
        $age = $employee->date_of_birth !== null
            ? (int) $employee->date_of_birth->diffInYears($periodEnd)
            : 30;

        $category = $age >= 60 ? 'above_60' : 'standard';
        $row = $this->lookup->findRow('SOCSO', $category, $socsoWageSen, $periodEnd);

        if ($row === null) {
            return ['employee_sen' => 0, 'employer_sen' => 0];
        }

        return [
            'employee_sen' => (int) ($row->employee_fixed_sen ?? 0),
            'employer_sen' => (int) ($row->employer_fixed_sen ?? 0),
        ];
    }
}
