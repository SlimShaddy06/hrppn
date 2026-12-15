<?php

declare(strict_types=1);

namespace App\Actions\Employee;

use App\Actions\Organization\GenerateStaffNumberAction;
use App\Enums\EmploymentStatus;
use App\Enums\SalaryChangeReason;
use App\Enums\ServiceEventType;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Employment;
use App\Models\SalaryHistory;
use App\Models\User;
use App\Support\MalaysianIcParser;
use App\Support\MoneyHelper;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class RegisterStaffAction
{
    public function __construct(
        protected GenerateStaffNumberAction $generateStaffNumber,
        protected RecordServiceEventAction $recordServiceEvent,
        protected SyncStaffUserAccountAction $syncStaffUserAccount,
    ) {}

    /**
     * @param  array<string, mixed>  $employeeData
     * @param  array<string, mixed>  $employmentData
     * @param  array{name?: string|null, email?: string|null, password?: string|null, role_name?: string|null, is_active?: bool}|null  $loginData
     */
    public function execute(
        Branch $branch,
        array $employeeData,
        array $employmentData,
        int|float|string $basicSalaryRm,
        ?array $loginData = null,
        ?User $actor = null,
    ): Employment {
        $zakatRm = $employeeData['zakat_amount_rm'] ?? 0;
        $employeeData['zakat_amount_sen'] = MoneyHelper::toCents(is_string($zakatRm) || is_int($zakatRm) || is_float($zakatRm) ? $zakatRm : 0);
        unset($employeeData['zakat_amount_rm']);

        if (($employeeData['family_members_count'] ?? null) === '') {
            $employeeData['family_members_count'] = null;
        }

        if (filled($employeeData['ic_no'] ?? null) && is_string($employeeData['ic_no'])) {
            $dob = MalaysianIcParser::extractDateOfBirth($employeeData['ic_no']);
            if ($dob !== null && empty($employeeData['date_of_birth'])) {
                $employeeData['date_of_birth'] = $dob->toDateString();
            }

            $gender = MalaysianIcParser::extractGender($employeeData['ic_no']);
            if ($gender !== null && empty($employeeData['gender'])) {
                $employeeData['gender'] = $gender->value;
            }
        }

        if ($loginData !== null && filled($loginData['email'] ?? null) && empty($employeeData['personal_email'])) {
            $employeeData['personal_email'] = mb_strtolower(trim((string) $loginData['email']));
        }

        $salarySen = MoneyHelper::toCents($basicSalaryRm);

        return DB::transaction(function () use ($branch, $employeeData, $employmentData, $salarySen, $loginData, $actor): Employment {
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

            $staffNo = trim((string) ($employmentData['staff_no'] ?? ''));
            if ($staffNo === '') {
                $staffNo = $this->generateStaffNumber->execute($branch);
            }

            $employmentData['branch_id'] = $branch->getKey();
            $employmentData['employee_id'] = $employee->getKey();
            $employmentData['staff_no'] = $staffNo;
            $employmentData['current_basic_salary_sen'] = $salarySen;
            $employmentData['status'] ??= EmploymentStatus::Active->value;

            /** @var Employment $employment */
            $employment = Employment::query()->create($employmentData);
            $joinedAt = CarbonImmutable::parse((string) $employment->joined_at);

            SalaryHistory::query()->create([
                'branch_id' => $employment->branch_id,
                'employment_id' => $employment->getKey(),
                'old_amount_sen' => 0,
                'new_amount_sen' => $salarySen,
                'effective_date' => $joinedAt->toDateString(),
                'reason' => SalaryChangeReason::Appointment,
                'notes' => __('hrppn.events.initial_appointment', ['staff_no' => $staffNo]),
            ]);

            $this->recordServiceEvent->execute(
                employment: $employment,
                eventType: ServiceEventType::Appointment,
                eventDate: $joinedAt,
                title: __('hrppn.events.initial_appointment', ['staff_no' => $staffNo]),
                effectiveDate: $joinedAt,
            );

            if ($loginData !== null && filled($loginData['email'] ?? null) && $actor instanceof User) {
                $this->syncStaffUserAccount->execute($employment, [
                    'mode' => 'create',
                    'name' => $loginData['name'] ?? $employee->full_name,
                    'email' => (string) $loginData['email'],
                    'password' => $loginData['password'] ?? null,
                    'role_name' => $loginData['role_name'] ?? null,
                    'is_active' => (bool) ($loginData['is_active'] ?? true),
                ], $actor);
            }

            return $employment;
        });
    }
}
