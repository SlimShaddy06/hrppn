<?php

declare(strict_types=1);

namespace App\Filament\Resources\Employments\Pages;

use App\Actions\Employee\RegisterStaffAction;
use App\Filament\Resources\Employments\EmploymentResource;
use App\Models\Branch;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use LogicException;

class CreateEmployment extends CreateRecord
{
    protected static string $resource = EmploymentResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $tenant = Filament::getTenant();
        if (! $tenant instanceof Branch) {
            throw new LogicException(__('hrppn.errors.branch_not_found'));
        }

        /** @var array<string, mixed> $employeeData */
        $employeeData = is_array($data['employee_data'] ?? null) ? $data['employee_data'] : [];
        $salaryRm = $data['current_basic_salary_rm'] ?? 0;
        unset($data['employee_data'], $data['current_basic_salary_rm']);

        return app(RegisterStaffAction::class)->execute(
            branch: $tenant,
            employeeData: $employeeData,
            employmentData: $data,
            basicSalaryRm: is_string($salaryRm) || is_int($salaryRm) || is_float($salaryRm) ? $salaryRm : 0,
        );
    }
}
