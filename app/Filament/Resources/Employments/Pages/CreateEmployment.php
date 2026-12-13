<?php

declare(strict_types=1);

namespace App\Filament\Resources\Employments\Pages;

use App\Actions\Employee\RecordServiceEventAction;
use App\Actions\Organization\GenerateStaffNumberAction;
use App\Enums\SalaryChangeReason;
use App\Enums\ServiceEventType;
use App\Filament\Resources\Employments\EmploymentResource;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Employment;
use App\Models\SalaryHistory;
use App\Support\MalaysianIcParser;
use App\Support\MoneyHelper;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreateEmployment extends CreateRecord
{
    protected static string $resource = EmploymentResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        /** @var array<string, mixed> $employeeData */
        $employeeData = is_array($data['employee_data'] ?? null) ? $data['employee_data'] : [];
        unset($data['employee_data']);

        $zakatRm = $employeeData['zakat_amount_rm'] ?? 0;
        $employeeData['zakat_amount_sen'] = MoneyHelper::toCents(is_string($zakatRm) || is_int($zakatRm) || is_float($zakatRm) ? $zakatRm : 0);
        unset($employeeData['zakat_amount_rm']);

        $salaryRm = $data['current_basic_salary_rm'] ?? 0;
        $salarySen = MoneyHelper::toCents(is_string($salaryRm) || is_int($salaryRm) || is_float($salaryRm) ? $salaryRm : 0);
        unset($data['current_basic_salary_rm']);

        return DB::transaction(function () use ($employeeData, $data, $salarySen): Employment {
            $employee = null;
            if (! empty($employeeData['ic_no']) && is_string($employeeData['ic_no'])) {
                $hash = MalaysianIcParser::hash($employeeData['ic_no']);
                $employee = Employee::query()->where('ic_no_hash', $hash)->first();
            }

            if ($employee === null) {
                /** @var Employee $employee */
                $employee = Employee::query()->create($employeeData);
            } else {
                $employee->update($employeeData);
            }

            $tenant = Filament::getTenant();
            $staffNo = trim((string) ($data['staff_no'] ?? ''));
            if ($staffNo === '' && $tenant instanceof Branch) {
                $staffNo = app(GenerateStaffNumberAction::class)->execute($tenant);
            }

            $data['employee_id'] = $employee->getKey();
            $data['staff_no'] = $staffNo;
            $data['current_basic_salary_sen'] = $salarySen;

            /** @var Employment $employment */
            $employment = Employment::query()->create($data);

            SalaryHistory::query()->create([
                'branch_id' => $employment->branch_id,
                'employment_id' => $employment->getKey(),
                'old_amount_sen' => 0,
                'new_amount_sen' => $salarySen,
                'effective_date' => $employment->joined_at->toDateString(),
                'reason' => SalaryChangeReason::Appointment,
                'notes' => __('hrppn.events.initial_appointment', ['staff_no' => $staffNo]),
            ]);

            app(RecordServiceEventAction::class)->execute(
                employment: $employment,
                eventType: ServiceEventType::Appointment,
                eventDate: $employment->joined_at,
                title: __('hrppn.events.initial_appointment', ['staff_no' => $staffNo]),
                effectiveDate: $employment->joined_at,
            );

            return $employment;
        });
    }
}
