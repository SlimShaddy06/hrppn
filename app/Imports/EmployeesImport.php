<?php

declare(strict_types=1);

namespace App\Imports;

use App\Actions\Employee\RecordServiceEventAction;
use App\Actions\Organization\GenerateStaffNumberAction;
use App\Enums\EmploymentStatus;
use App\Enums\MaritalStatus;
use App\Enums\SalaryChangeReason;
use App\Enums\ServiceEventType;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Employment;
use App\Models\EmploymentType;
use App\Models\Position;
use App\Models\SalaryHistory;
use App\Support\MalaysianIcParser;
use App\Support\MoneyHelper;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Throwable;

class EmployeesImport implements ToCollection, WithHeadingRow
{
    public int $importedCount = 0;

    /**
     * @var array<int, array{row: int, message: string}>
     */
    public array $rowErrors = [];

    public function __construct(
        protected Branch $branch,
    ) {}

    /**
     * @param  Collection<int, Collection<string, mixed>>  $rows
     */
    public function collection(Collection $rows): void
    {
        $generateStaffNo = app(GenerateStaffNumberAction::class);
        $recordServiceEvent = app(RecordServiceEventAction::class);

        foreach ($rows as $index => $row) {
            $rowNumber = $index + 2; // heading row is 1

            try {
                $this->processRow($row, $rowNumber, $generateStaffNo, $recordServiceEvent);
                $this->importedCount++;
            } catch (Throwable $e) {
                $this->rowErrors[] = [
                    'row' => $rowNumber,
                    'message' => $e->getMessage(),
                ];
            }
        }
    }

    /**
     * @param  Collection<string, mixed>  $row
     */
    protected function processRow(
        Collection $row,
        int $rowNumber,
        GenerateStaffNumberAction $generateStaffNo,
        RecordServiceEventAction $recordServiceEvent,
    ): void {
        $fullName = trim((string) ($row['full_name'] ?? ''));
        if ($fullName === '') {
            throw new \InvalidArgumentException(__('hrppn.import.errors.missing_full_name', ['row' => $rowNumber]));
        }

        $icNoRaw = trim((string) ($row['ic_no'] ?? ''));
        $passportNo = trim((string) ($row['passport_no'] ?? ''));

        if ($icNoRaw === '' && $passportNo === '') {
            throw new \InvalidArgumentException(__('hrppn.import.errors.missing_identity', ['row' => $rowNumber]));
        }

        $icHash = null;
        if ($icNoRaw !== '') {
            if (! MalaysianIcParser::isValid($icNoRaw)) {
                throw new \InvalidArgumentException(__('hrppn.import.errors.invalid_ic', ['row' => $rowNumber, 'ic' => $icNoRaw]));
            }

            $icHash = MalaysianIcParser::hash($icNoRaw);
            if (Employee::query()->where('ic_no_hash', $icHash)->exists()) {
                throw new \InvalidArgumentException(__('hrppn.import.errors.duplicate_ic', ['row' => $rowNumber, 'ic' => MalaysianIcParser::maskIc($icNoRaw)]));
            }
        }

        $typeCode = strtoupper(trim((string) ($row['employment_type_code'] ?? '')));
        /** @var EmploymentType|null $employmentType */
        $employmentType = EmploymentType::query()
            ->whereRaw('UPPER(code) = ?', [$typeCode])
            ->first();

        if ($employmentType === null) {
            throw new \InvalidArgumentException(__('hrppn.import.errors.invalid_employment_type', ['row' => $rowNumber, 'code' => $typeCode]));
        }

        $joinedAtRaw = trim((string) ($row['joined_at'] ?? ''));
        try {
            $joinedAt = $joinedAtRaw !== '' ? Carbon::parse($joinedAtRaw) : now();
        } catch (Throwable) {
            throw new \InvalidArgumentException(__('hrppn.import.errors.invalid_date', ['row' => $rowNumber, 'date' => $joinedAtRaw]));
        }

        $salaryRaw = $row['basic_salary_rm'] ?? 0;
        $salarySen = MoneyHelper::toCents(is_string($salaryRaw) || is_int($salaryRaw) || is_float($salaryRaw) ? $salaryRaw : 0);

        $staffNo = trim((string) ($row['staff_no'] ?? ''));
        if ($staffNo !== '') {
            $staffNoExists = Employment::query()
                ->withoutGlobalScope('branch')
                ->where('branch_id', $this->branch->getKey())
                ->where('staff_no', $staffNo)
                ->exists();

            if ($staffNoExists) {
                throw new \InvalidArgumentException(__('hrppn.import.errors.duplicate_staff_no', ['row' => $rowNumber, 'staff_no' => $staffNo]));
            }
        }

        $departmentCode = strtoupper(trim((string) ($row['department_code'] ?? '')));
        $departmentId = $departmentCode !== ''
            ? Department::query()
                ->withoutGlobalScope('branch')
                ->where('branch_id', $this->branch->getKey())
                ->whereRaw('UPPER(code) = ?', [$departmentCode])
                ->value('id')
            : null;

        $positionCode = strtoupper(trim((string) ($row['position_code'] ?? '')));
        $positionId = $positionCode !== ''
            ? Position::query()
                ->withoutGlobalScope('branch')
                ->where('branch_id', $this->branch->getKey())
                ->whereRaw('UPPER(code) = ?', [$positionCode])
                ->value('id')
            : null;

        $maritalStatus = MaritalStatus::tryFrom(strtolower(trim((string) ($row['marital_status'] ?? ''))));

        DB::transaction(function () use (
            $fullName,
            $icNoRaw,
            $passportNo,
            $row,
            $maritalStatus,
            $employmentType,
            $departmentId,
            $positionId,
            $joinedAt,
            $salarySen,
            $staffNo,
            $generateStaffNo,
            $recordServiceEvent,
        ): void {
            /** @var Employee $employee */
            $employee = Employee::query()->create([
                'full_name' => $fullName,
                'ic_no' => $icNoRaw !== '' ? $icNoRaw : null,
                'passport_no' => $passportNo !== '' ? $passportNo : null,
                'phone' => trim((string) ($row['phone'] ?? '')) ?: null,
                'personal_email' => trim((string) ($row['personal_email'] ?? '')) ?: null,
                'marital_status' => $maritalStatus,
                'epf_no' => trim((string) ($row['epf_no'] ?? '')) ?: null,
                'socso_no' => trim((string) ($row['socso_no'] ?? '')) ?: null,
                'income_tax_no' => trim((string) ($row['income_tax_no'] ?? '')) ?: null,
                'bank_name' => trim((string) ($row['bank_name'] ?? '')) ?: null,
                'bank_account_no' => trim((string) ($row['bank_account_no'] ?? '')) ?: null,
            ]);

            $resolvedStaffNo = $staffNo !== '' ? $staffNo : $generateStaffNo->execute($this->branch);

            /** @var Employment $employment */
            $employment = Employment::query()
                ->withoutGlobalScope('branch')
                ->create([
                    'employee_id' => $employee->getKey(),
                    'branch_id' => $this->branch->getKey(),
                    'staff_no' => $resolvedStaffNo,
                    'department_id' => $departmentId,
                    'position_id' => $positionId,
                    'employment_type_id' => $employmentType->getKey(),
                    'joined_at' => $joinedAt->toDateString(),
                    'current_basic_salary_sen' => $salarySen,
                    'status' => EmploymentStatus::Active,
                    'is_archived' => false,
                ]);

            SalaryHistory::query()
                ->withoutGlobalScope('branch')
                ->create([
                    'branch_id' => $this->branch->getKey(),
                    'employment_id' => $employment->getKey(),
                    'old_amount_sen' => 0,
                    'new_amount_sen' => $salarySen,
                    'effective_date' => $joinedAt->toDateString(),
                    'reason' => SalaryChangeReason::Appointment,
                    'notes' => __('hrppn.import.initial_salary_note'),
                ]);

            $recordServiceEvent->execute(
                employment: $employment,
                eventType: ServiceEventType::Appointment,
                eventDate: $joinedAt,
                title: __('hrppn.events.initial_appointment', ['staff_no' => $resolvedStaffNo]),
                effectiveDate: $joinedAt,
            );
        });
    }
}
