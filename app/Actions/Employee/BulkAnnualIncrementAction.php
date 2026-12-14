<?php

declare(strict_types=1);

namespace App\Actions\Employee;

use App\Enums\CalculationType;
use App\Enums\EmploymentStatus;
use App\Enums\SalaryChangeReason;
use App\Models\Employment;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BulkAnnualIncrementAction
{
    public function __construct(
        protected UpdateBasicSalaryAction $updateBasicSalary,
    ) {}

    /**
     * Apply bulk salary increment (fixed sen or percentage in basis points) to eligible employments.
     *
     * @param  Collection<int, Employment>  $employments
     */
    public function execute(
        Collection $employments,
        CalculationType $mode,
        int $value,
        CarbonInterface $effectiveDate,
        ?string $notes = null,
    ): int {
        if ($value <= 0) {
            return 0;
        }

        return DB::transaction(function () use ($employments, $mode, $value, $effectiveDate, $notes): int {
            $updated = 0;

            foreach ($employments as $employment) {
                if ($employment->is_archived || $employment->status !== EmploymentStatus::Active) {
                    continue;
                }

                $incrementSen = $mode === CalculationType::PercentOfBasic
                    ? (int) round(($employment->current_basic_salary_sen * $value) / 10000)
                    : $value;

                if ($incrementSen <= 0) {
                    continue;
                }

                $newSalarySen = $employment->current_basic_salary_sen + $incrementSen;

                $this->updateBasicSalary->execute(
                    employment: $employment,
                    newAmountSen: $newSalarySen,
                    effectiveDate: $effectiveDate,
                    reason: SalaryChangeReason::AnnualIncrement,
                    notes: $notes,
                );

                $updated++;
            }

            return $updated;
        });
    }
}
