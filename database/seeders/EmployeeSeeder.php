<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Employee\RecordServiceEventAction;
use App\Actions\Organization\GenerateStaffNumberAction;
use App\Enums\EmploymentStatus;
use App\Enums\MaritalStatus;
use App\Enums\PcbCategory;
use App\Enums\SalaryChangeReason;
use App\Enums\ServiceEventType;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Employment;
use App\Models\EmploymentType;
use App\Models\Position;
use App\Models\SalaryHistory;
use App\Models\Unit;
use App\Models\User;
use App\Support\MalaysianIcParser;
use Illuminate\Database\Seeder;

class EmployeeSeeder extends Seeder
{
    public function run(): void
    {
        $branches = Branch::query()->orderBy('id')->get();
        if ($branches->isEmpty()) {
            return;
        }

        $types = EmploymentType::query()->get();
        if ($types->isEmpty()) {
            return;
        }

        $generateStaffNo = app(GenerateStaffNumberAction::class);
        $recordServiceEvent = app(RecordServiceEventAction::class);
        $linkedUser = User::query()->where('email', 'staf.bst@ppnt.test')->first();

        $sampleNames = [
            'Mohd Faizal bin Razak', 'Norazlina binti Ismail', 'Hafizuddin bin Yusof', 'Siti Aminah binti Ahmad',
            'Zulhilmi bin Salleh', 'Nurul Huda binti Othman', 'Azlan bin Mohamad', 'Farah Wahida binti Hashim',
            'Khairul Anuar bin Ibrahim', 'Rosmawati binti Zakaria', 'Syafiq bin Mansor', 'Noor Aini binti Bakar',
            'Firdaus bin Harun', 'Wan Norhayati binti Wan Ali', 'Tengku Iskandar bin Tengku Muda', 'Suhaila binti Ramli',
            'Amirul Hakim bin Azmi', 'Zainab binti Sulaiman', 'Ridzuan bin Che Hassan', 'Asmah binti Daud',
            'Haziq bin Kamaruddin', 'Nur Syuhada binti Rashid', 'Lokman Hakim bin Omar', 'Mastura binti Mahmud',
            'Shahrul Nizam bin Latif', 'Aisyah binti Mustapha', 'Nazri bin Hamid', 'Salina binti Ghazali',
            'Irwan Shah bin Jaafar', 'Hasnah binti Mat Ali',
        ];

        $salaryBandsSen = [170000, 195000, 220000, 260000, 310000, 380000, 450000, 520000];

        foreach ($sampleNames as $index => $fullName) {
            $branch = $branches[$index % $branches->count()];
            $type = $types[$index % $types->count()];

            $birthYear = str_pad((string) (75 + ($index % 23)), 2, '0', STR_PAD_LEFT);
            $birthMonth = str_pad((string) (($index % 12) + 1), 2, '0', STR_PAD_LEFT);
            $birthDay = str_pad((string) (($index % 26) + 1), 2, '0', STR_PAD_LEFT);
            $genderDigit = str_contains($fullName, 'binti') ? '2' : '1';
            $ic = "{$birthYear}{$birthMonth}{$birthDay}-11-50{$index}{$genderDigit}";
            $ic = substr(MalaysianIcParser::normalize($ic), 0, 11).$genderDigit;

            $icHash = MalaysianIcParser::hash($ic);
            if (Employee::query()->where('ic_no_hash', $icHash)->exists()) {
                continue;
            }

            $userId = ($branch->code === 'PPK-BST' && $linkedUser !== null && ! Employee::query()->where('user_id', $linkedUser->getKey())->exists())
                ? $linkedUser->getKey()
                : null;

            /** @var Employee $employee */
            $employee = Employee::query()->create([
                'user_id' => $userId,
                'full_name' => $fullName,
                'ic_no' => $ic,
                'race' => 'Melayu',
                'religion' => 'Islam',
                'marital_status' => $index % 3 === 0 ? MaritalStatus::Single : MaritalStatus::Married,
                'nationality' => 'Malaysia',
                'phone' => '01'.(($index % 8) + 1).'-'.str_pad((string) (3001000 + $index * 137), 7, '0', STR_PAD_LEFT),
                'personal_email' => 'staf'.($index + 1).'@ppnt.test',
                'epf_no' => (string) (20000000 + $index),
                'socso_no' => MalaysianIcParser::normalize($ic),
                'pcb_category' => $index % 3 === 0 ? PcbCategory::Single : PcbCategory::MarriedSpouseWorking,
                'bank_name' => $index % 2 === 0 ? 'Bank Islam' : 'Maybank',
                'bank_account_no' => '1301702000'.str_pad((string) ($index + 10), 4, '0', STR_PAD_LEFT),
            ]);

            $department = Department::query()
                ->withoutGlobalScope('branch')
                ->where('branch_id', $branch->getKey())
                ->inRandomOrder()
                ->first();

            $unit = $department !== null
                ? Unit::query()
                    ->withoutGlobalScope('branch')
                    ->where('department_id', $department->getKey())
                    ->first()
                : null;

            $position = Position::query()
                ->withoutGlobalScope('branch')
                ->where('branch_id', $branch->getKey())
                ->inRandomOrder()
                ->first();

            $joinedAt = now()->subMonths(6 + ($index * 2))->startOfDay();
            $salarySen = $salaryBandsSen[$index % count($salaryBandsSen)];
            $staffNo = $generateStaffNo->execute($branch);

            /** @var Employment $employment */
            $employment = Employment::query()
                ->withoutGlobalScope('branch')
                ->create([
                    'employee_id' => $employee->getKey(),
                    'branch_id' => $branch->getKey(),
                    'staff_no' => $staffNo,
                    'department_id' => $department?->getKey(),
                    'unit_id' => $unit?->getKey(),
                    'position_id' => $position?->getKey(),
                    'grade_id' => null,
                    'employment_type_id' => $type->getKey(),
                    'joined_at' => $joinedAt->toDateString(),
                    'confirmed_at' => $type->code === 'PERMANENT' ? $joinedAt->copy()->addMonths(6)->toDateString() : null,
                    'current_basic_salary_sen' => $salarySen,
                    'status' => EmploymentStatus::Active,
                    'is_archived' => false,
                ]);

            SalaryHistory::query()
                ->withoutGlobalScope('branch')
                ->create([
                    'branch_id' => $branch->getKey(),
                    'employment_id' => $employment->getKey(),
                    'old_amount_sen' => 0,
                    'new_amount_sen' => $salarySen,
                    'effective_date' => $joinedAt->toDateString(),
                    'reason' => SalaryChangeReason::Appointment,
                    'notes' => 'Lantikan demo Fasa 2',
                ]);

            $recordServiceEvent->execute(
                employment: $employment,
                eventType: ServiceEventType::Appointment,
                eventDate: $joinedAt,
                title: __('hrppn.events.initial_appointment', ['staff_no' => $staffNo]),
                effectiveDate: $joinedAt,
            );
        }
    }
}
