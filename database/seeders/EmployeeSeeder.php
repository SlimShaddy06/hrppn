<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Employee\RecordServiceEventAction;
use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\MaritalStatus;
use App\Enums\PcbCategory;
use App\Enums\ServiceEventType;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Employment;
use App\Models\EmploymentType;
use App\Models\Grade;
use App\Models\Position;
use App\Models\ServiceEvent;
use App\Models\Unit;
use App\Models\User;
use App\Support\BranchContext;
use App\Support\MalaysianIcParser;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

class EmployeeSeeder extends Seeder
{
    public function run(): void
    {
        $branches = Branch::query()->orderBy('id')->get();
        if ($branches->isEmpty()) {
            return;
        }

        /** @var array<string, EmploymentType> $employmentTypes */
        $employmentTypes = EmploymentType::query()
            ->get()
            ->keyBy('code')
            ->all();

        if (! isset($employmentTypes['PERMANENT'])) {
            return;
        }

        $recordServiceEvent = app(RecordServiceEventAction::class);

        activity()->disableLogging();

        try {
            foreach ($branches as $branch) {
                app(BranchContext::class)->setBranch($branch);

                if ($branch->code === 'PPN') {
                    $this->seedPpnEmployees($branch, $employmentTypes, $recordServiceEvent);

                    continue;
                }

                $this->seedPpkEmployees($branch, $employmentTypes, $recordServiceEvent);
            }
        } finally {
            app(BranchContext::class)->clear();
            activity()->enableLogging();
        }
    }

    /**
     * @param  array<string, EmploymentType>  $employmentTypes
     */
    private function seedPpnEmployees(
        Branch $branch,
        array $employmentTypes,
        RecordServiceEventAction $recordServiceEvent,
    ): void {
        /** @var list<array{
         *   staff_no: string,
         *   full_name: string,
         *   ic_no: string,
         *   gender: string,
         *   position: string,
         *   grade: string,
         *   department: string,
         *   joined_at: string,
         *   employment_type: string,
         *   phone: string,
         *   email: string,
         *   entitled_days: int,
         *   used_days: int
         * }> $ppnStaff */
        $ppnStaff = require database_path('seeders/data/ppn_staff.php');

        /** @var array<string, Department> $departments */
        $departments = Department::query()
            ->withoutGlobalScope('branch')
            ->where('branch_id', $branch->getKey())
            ->get()
            ->keyBy('name_ms')
            ->all();

        /** @var array<int, Unit> $unitsByDept */
        $unitsByDept = Unit::query()
            ->withoutGlobalScope('branch')
            ->where('branch_id', $branch->getKey())
            ->get()
            ->keyBy('department_id')
            ->all();

        /** @var array<string, Grade> $grades */
        $grades = Grade::query()
            ->get()
            ->keyBy('code')
            ->all();

        /** @var array<string, Position> $positions */
        $positions = Position::query()
            ->withoutGlobalScope('branch')
            ->where('branch_id', $branch->getKey())
            ->get()
            ->keyBy(fn (Position $position): string => $position->department_id.'||'.$position->name_ms.'||'.$position->grade_id)
            ->all();

        $hrPpnUserId = User::query()
            ->where('email', 'hrppn@ppn.test')
            ->value('id');

        $banks = ['Maybank', 'CIMB Bank', 'Bank Islam', 'RHB Bank'];

        foreach ($ppnStaff as $index => $row) {
            $dept = $departments[$row['department']] ?? null;
            $grade = $grades[$row['grade']] ?? null;
            $positionKey = ($dept?->getKey() ?? 0).'||'.$row['position'].'||'.($grade?->getKey() ?? 0);
            $position = $positions[$positionKey] ?? null;
            $unit = $dept !== null ? ($unitsByDept[$dept->getKey()] ?? null) : null;
            $empType = $employmentTypes[$row['employment_type']] ?? $employmentTypes['PERMANENT'];

            [$race, $religion] = $this->inferDemographics($row['full_name']);
            $marital = ($index % 3 === 0) ? MaritalStatus::Single : MaritalStatus::Married;
            $pcbCategory = $marital === MaritalStatus::Single
                ? PcbCategory::Single
                : PcbCategory::MarriedSpouseWorking;
            $hasZakat = $religion === 'Islam' && ($index % 2 === 0);

            $employee = $this->upsertEmployee([
                'user_id' => $row['staff_no'] === 'HR002' ? $hrPpnUserId : null,
                'full_name' => $row['full_name'],
                'ic_no' => $row['ic_no'],
                'date_of_birth' => MalaysianIcParser::extractDateOfBirth($row['ic_no'])?->toDateString() ?? '1990-01-01',
                'gender' => $row['gender'] === 'female' ? Gender::Female : Gender::Male,
                'race' => $race,
                'religion' => $religion,
                'marital_status' => $marital,
                'nationality' => 'Warganegara',
                'permanent_address' => 'Kuala Terengganu, Terengganu',
                'correspondence_address' => 'Ibu Pejabat PPN Terengganu, Kuala Terengganu',
                'phone' => $row['phone'],
                'personal_email' => $row['email'],
                'bank_name' => $banks[$index % count($banks)],
                'bank_account_no' => sprintf('1120%08d', $index + 1),
                'epf_no' => sprintf('EPF%06d', $index + 101),
                'socso_no' => sprintf('SOC%06d', $index + 101),
                'pcb_category' => $pcbCategory,
                'has_zakat' => $hasZakat,
                'zakat_amount_sen' => $hasZakat ? 2500 : 0,
                'epf_employee_rate' => 11.0,
            ]);

            $joinedAt = CarbonImmutable::parse($row['joined_at']);
            $isPermanent = $row['employment_type'] === 'PERMANENT';

            $this->upsertEmployment(
                branch: $branch,
                employee: $employee,
                staffNo: $row['staff_no'],
                attributes: [
                    'department_id' => $dept?->getKey(),
                    'unit_id' => $unit?->getKey(),
                    'position_id' => $position?->getKey(),
                    'grade_id' => $grade?->getKey(),
                    'employment_type_id' => $empType->getKey(),
                    'joined_at' => $joinedAt->toDateString(),
                    'confirmed_at' => $isPermanent ? $joinedAt->addMonths(6)->toDateString() : null,
                    'current_basic_salary_sen' => $this->salaryForGrade($row['grade'], $index),
                    'status' => EmploymentStatus::Active,
                    'is_archived' => false,
                ],
                joinedAt: $joinedAt,
                recordServiceEvent: $recordServiceEvent,
            );
        }
    }

    /**
     * Seed 3 personnel per PPK: 1 Pentadbir + 2 Staf.
     *
     * @param  array<string, EmploymentType>  $employmentTypes
     */
    private function seedPpkEmployees(
        Branch $branch,
        array $employmentTypes,
        RecordServiceEventAction $recordServiceEvent,
    ): void {
        /** @var array<string, Department> $departments */
        $departments = Department::query()
            ->withoutGlobalScope('branch')
            ->where('branch_id', $branch->getKey())
            ->get()
            ->keyBy('code')
            ->all();

        /** @var array<int, Unit> $unitsByDept */
        $unitsByDept = Unit::query()
            ->withoutGlobalScope('branch')
            ->where('branch_id', $branch->getKey())
            ->get()
            ->keyBy('department_id')
            ->all();

        /** @var array<string, Position> $positions */
        $positions = Position::query()
            ->withoutGlobalScope('branch')
            ->where('branch_id', $branch->getKey())
            ->get()
            ->keyBy('code')
            ->all();

        $ppkRoster = $this->ppkRosterByBranchCode($branch->code);
        $empType = $employmentTypes['PERMANENT'];

        foreach ($ppkRoster as $index => $item) {
            $linkedUserId = null;
            if ($item['user_email'] !== null) {
                $linkedUserId = User::query()
                    ->where('email', $item['user_email'])
                    ->value('id');
            }

            $dept = $departments[$item['dept']] ?? null;
            $unit = $dept !== null ? ($unitsByDept[$dept->getKey()] ?? null) : null;
            $position = $positions[$item['position']] ?? null;

            $employee = $this->upsertEmployee([
                'user_id' => $linkedUserId,
                'full_name' => $item['full_name'],
                'ic_no' => $item['ic_no'],
                'date_of_birth' => MalaysianIcParser::extractDateOfBirth($item['ic_no'])?->toDateString() ?? '1990-01-01',
                'gender' => $item['gender'],
                'race' => 'Melayu',
                'religion' => 'Islam',
                'marital_status' => $index === 0 ? MaritalStatus::Married : MaritalStatus::Single,
                'nationality' => 'Warganegara',
                'permanent_address' => ($branch->city ?? 'Terengganu').', Terengganu',
                'correspondence_address' => ($branch->city ?? 'Terengganu').', Terengganu',
                'phone' => $item['phone'],
                'personal_email' => $item['email'],
                'bank_name' => $index === 0 ? 'Bank Islam' : ($index === 1 ? 'Maybank' : 'CIMB Bank'),
                'bank_account_no' => sprintf('1301%08d', ($branch->getKey() * 10) + $index + 1),
                'epf_no' => sprintf('EPF%06d', ($branch->getKey() * 100) + $index + 1),
                'socso_no' => sprintf('SOC%06d', ($branch->getKey() * 100) + $index + 1),
                'pcb_category' => $index === 0 ? PcbCategory::MarriedSpouseWorking : PcbCategory::Single,
                'has_zakat' => $index === 0,
                'zakat_amount_sen' => $index === 0 ? 3500 : 0,
                'epf_employee_rate' => 11.0,
            ]);

            $joinedAt = CarbonImmutable::parse($item['joined_at']);
            $staffNo = sprintf('%s-%04d', $branch->code, $index + 1);

            $this->upsertEmployment(
                branch: $branch,
                employee: $employee,
                staffNo: $staffNo,
                attributes: [
                    'department_id' => $dept?->getKey(),
                    'unit_id' => $unit?->getKey(),
                    'position_id' => $position?->getKey(),
                    'grade_id' => null,
                    'employment_type_id' => $empType->getKey(),
                    'joined_at' => $joinedAt->toDateString(),
                    'confirmed_at' => $joinedAt->addMonths(6)->toDateString(),
                    'current_basic_salary_sen' => $item['salary_sen'],
                    'status' => EmploymentStatus::Active,
                    'is_archived' => false,
                ],
                joinedAt: $joinedAt,
                recordServiceEvent: $recordServiceEvent,
            );
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function upsertEmployee(array $attributes): Employee
    {
        $icHash = MalaysianIcParser::hash((string) $attributes['ic_no']);

        /** @var Employee|null $existing */
        $existing = Employee::query()
            ->where('ic_no_hash', $icHash)
            ->first();

        if ($existing !== null) {
            $existing->update($attributes);

            return $existing;
        }

        return Employee::query()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function upsertEmployment(
        Branch $branch,
        Employee $employee,
        string $staffNo,
        array $attributes,
        CarbonImmutable $joinedAt,
        RecordServiceEventAction $recordServiceEvent,
    ): void {
        /** @var Employment|null $existing */
        $existing = Employment::query()
            ->withoutGlobalScope('branch')
            ->where('branch_id', $branch->getKey())
            ->where('staff_no', $staffNo)
            ->first();

        if ($existing !== null) {
            $existing->update($attributes + ['employee_id' => $employee->getKey()]);

            return;
        }

        /** @var Employment $employment */
        $employment = Employment::query()->create($attributes + [
            'branch_id' => $branch->getKey(),
            'employee_id' => $employee->getKey(),
            'staff_no' => $staffNo,
        ]);

        if (! ServiceEvent::query()->withoutGlobalScope('branch')->where('employment_id', $employment->getKey())->exists()) {
            $recordServiceEvent->execute(
                employment: $employment,
                eventType: ServiceEventType::Appointment,
                eventDate: $joinedAt,
                title: __('hrppn.events.initial_appointment', ['staff_no' => $staffNo]),
                effectiveDate: $joinedAt,
            );
        }
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function inferDemographics(string $fullName): array
    {
        if (str_contains($fullName, 'a/l') || str_contains($fullName, 'a/p')) {
            return ['India', 'Hindu'];
        }

        $firstToken = strtok($fullName, ' ') ?: '';
        $chineseSurnames = ['Tan', 'Lim', 'Wong', 'Chong', 'Lee', 'Ng', 'Goh', 'Yap', 'Ong', 'Liew', 'Teoh', 'Chan', 'Khoo', 'Lau', 'Sim', 'Chua'];

        if (in_array($firstToken, $chineseSurnames, true)) {
            return ['Cina', 'Buddha'];
        }

        return ['Melayu', 'Islam'];
    }

    private function salaryForGrade(string $gradeCode, int $seedIndex): int
    {
        preg_match('/(\d+)/', $gradeCode, $matches);
        $level = (int) ($matches[1] ?? 19);

        $baseSen = match (true) {
            $level >= 52 => 780000,
            $level >= 48 => 680000,
            $level >= 44 => 560000,
            $level >= 41 => 460000,
            $level >= 32 => 390000,
            $level >= 29 => 330000,
            $level >= 22 => 270000,
            $level >= 19 => 230000,
            $level >= 14 => 200000,
            default => 175000,
        };

        return $baseSen + (($seedIndex % 5) * 15000);
    }

    /**
     * @return list<array{
     *   full_name: string,
     *   ic_no: string,
     *   gender: Gender,
     *   dept: string,
     *   position: string,
     *   joined_at: string,
     *   salary_sen: int,
     *   phone: string,
     *   email: string,
     *   user_email: string|null
     * }>
     */
    private function ppkRosterByBranchCode(string $branchCode): array
    {
        return match ($branchCode) {
            'PPKBESUT' => [
                [
                    'full_name' => 'Che Ku Roslan bin Che Ku Muda',
                    'ic_no' => '780415-11-5211',
                    'gender' => Gender::Male,
                    'dept' => 'ADM',
                    'position' => 'MGR',
                    'joined_at' => '2016-02-01',
                    'salary_sen' => 450000,
                    'phone' => '019-9110001',
                    'email' => 'admin.bst@ppn.test',
                    'user_email' => 'admin.bst@ppn.test',
                ],
                [
                    'full_name' => 'Ahmad Firdaus bin Zakaria',
                    'ic_no' => '910514-11-5321',
                    'gender' => Gender::Male,
                    'dept' => 'ADM',
                    'position' => 'CLK',
                    'joined_at' => '2021-03-01',
                    'salary_sen' => 240000,
                    'phone' => '012-9110002',
                    'email' => 'staf.bst@ppn.test',
                    'user_email' => 'staf.bst@ppn.test',
                ],
                [
                    'full_name' => 'Nurul Hidayah binti Othman',
                    'ic_no' => '940822-11-5432',
                    'gender' => Gender::Female,
                    'dept' => 'FIN',
                    'position' => 'ACC',
                    'joined_at' => '2022-06-15',
                    'salary_sen' => 280000,
                    'phone' => '013-9110003',
                    'email' => 'hidayah.bst@ppn.test',
                    'user_email' => null,
                ],
            ],
            'PPKKTERENGGANU' => [
                [
                    'full_name' => 'Wan Mohd Hafizuddin bin Wan Ali',
                    'ic_no' => '790612-11-5213',
                    'gender' => Gender::Male,
                    'dept' => 'ADM',
                    'position' => 'MGR',
                    'joined_at' => '2015-05-01',
                    'salary_sen' => 460000,
                    'phone' => '019-9220001',
                    'email' => 'admin.ktg@ppn.test',
                    'user_email' => 'admin.ktg@ppn.test',
                ],
                [
                    'full_name' => 'Siti Aishah binti Ramli',
                    'ic_no' => '920318-11-5324',
                    'gender' => Gender::Female,
                    'dept' => 'ADM',
                    'position' => 'CLK',
                    'joined_at' => '2020-08-01',
                    'salary_sen' => 235000,
                    'phone' => '012-9220002',
                    'email' => 'aishah.ktg@ppn.test',
                    'user_email' => null,
                ],
                [
                    'full_name' => 'Mohd Syafiq bin Razak',
                    'ic_no' => '931109-11-5435',
                    'gender' => Gender::Male,
                    'dept' => 'AGR',
                    'position' => 'SUP',
                    'joined_at' => '2021-11-01',
                    'salary_sen' => 275000,
                    'phone' => '013-9220003',
                    'email' => 'syafiq.ktg@ppn.test',
                    'user_email' => null,
                ],
            ],
            default => [
                [
                    'full_name' => 'Tengku Azman bin Tengku Ismail',
                    'ic_no' => '800921-11-5215',
                    'gender' => Gender::Male,
                    'dept' => 'ADM',
                    'position' => 'MGR',
                    'joined_at' => '2014-09-01',
                    'salary_sen' => 470000,
                    'phone' => '019-9330001',
                    'email' => 'admin.kmn@ppn.test',
                    'user_email' => 'admin.kmn@ppn.test',
                ],
                [
                    'full_name' => 'Noraziah binti Salleh',
                    'ic_no' => '950210-11-5326',
                    'gender' => Gender::Female,
                    'dept' => 'FIN',
                    'position' => 'ACC',
                    'joined_at' => '2022-01-15',
                    'salary_sen' => 290000,
                    'phone' => '012-9330002',
                    'email' => 'noraziah.kmn@ppn.test',
                    'user_email' => null,
                ],
                [
                    'full_name' => 'Muhammad Faris bin Kamaruddin',
                    'ic_no' => '960725-11-5437',
                    'gender' => Gender::Male,
                    'dept' => 'AGR',
                    'position' => 'SUP',
                    'joined_at' => '2023-04-01',
                    'salary_sen' => 260000,
                    'phone' => '013-9330003',
                    'email' => 'faris.kmn@ppn.test',
                    'user_email' => null,
                ],
            ],
        };
    }
}
