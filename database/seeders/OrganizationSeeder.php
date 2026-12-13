<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Position;
use App\Models\Unit;
use Illuminate\Database\Seeder;

class OrganizationSeeder extends Seeder
{
    public function run(): void
    {
        $departmentsTemplate = [
            ['code' => 'ADM', 'name_ms' => 'Pentadbiran & Sumber Manusia', 'name_en' => 'Administration & Human Resources'],
            ['code' => 'FIN', 'name_ms' => 'Kewangan & Akaun', 'name_en' => 'Finance & Accounts'],
            ['code' => 'AGR', 'name_ms' => 'Operasi Ladang & Pemasaran', 'name_en' => 'Farm Operations & Marketing'],
        ];

        $unitsTemplate = [
            'ADM' => ['code' => 'HRU', 'name_ms' => 'Unit Sumber Manusia', 'name_en' => 'Human Resource Unit'],
            'FIN' => ['code' => 'PAY', 'name_ms' => 'Unit Gaji & Akaun', 'name_en' => 'Payroll & Accounts Unit'],
            'AGR' => ['code' => 'MKT', 'name_ms' => 'Unit Input Pertanian', 'name_en' => 'Agricultural Input Unit'],
        ];

        $positionsTemplate = [
            ['dept' => 'ADM', 'code' => 'MGR', 'name_ms' => 'Pengurus Cawangan', 'name_en' => 'Branch Manager', 'headcount' => 1],
            ['dept' => 'ADM', 'code' => 'CLK', 'name_ms' => 'Kerani Pentadbiran', 'name_en' => 'Administrative Clerk', 'headcount' => 3],
            ['dept' => 'FIN', 'code' => 'ACC', 'name_ms' => 'Penolong Akauntan', 'name_en' => 'Assistant Accountant', 'headcount' => 2],
            ['dept' => 'AGR', 'code' => 'SUP', 'name_ms' => 'Penyelia Operasi', 'name_en' => 'Operations Supervisor', 'headcount' => 3],
            ['dept' => 'AGR', 'code' => 'GEN', 'name_ms' => 'Pekerja Am / Pemandu', 'name_en' => 'General Worker / Driver', 'headcount' => 5],
        ];

        $branches = Branch::query()->get();

        foreach ($branches as $branch) {
            $deptMap = [];

            foreach ($departmentsTemplate as $deptData) {
                /** @var Department $dept */
                $dept = Department::query()
                    ->withoutGlobalScope('branch')
                    ->updateOrCreate(
                        ['branch_id' => $branch->getKey(), 'code' => $deptData['code']],
                        $deptData + ['branch_id' => $branch->getKey(), 'is_active' => true],
                    );

                $deptMap[$deptData['code']] = $dept;

                $unitData = $unitsTemplate[$deptData['code']];
                Unit::query()
                    ->withoutGlobalScope('branch')
                    ->updateOrCreate(
                        [
                            'branch_id' => $branch->getKey(),
                            'department_id' => $dept->getKey(),
                            'code' => $unitData['code'],
                        ],
                        $unitData + [
                            'branch_id' => $branch->getKey(),
                            'department_id' => $dept->getKey(),
                            'is_active' => true,
                        ],
                    );
            }

            foreach ($positionsTemplate as $posData) {
                $dept = $deptMap[$posData['dept']];
                Position::query()
                    ->withoutGlobalScope('branch')
                    ->updateOrCreate(
                        ['branch_id' => $branch->getKey(), 'code' => $posData['code']],
                        [
                            'branch_id' => $branch->getKey(),
                            'department_id' => $dept->getKey(),
                            'grade_id' => null, // Intentionally works without grades
                            'code' => $posData['code'],
                            'name_ms' => $posData['name_ms'],
                            'name_en' => $posData['name_en'],
                            'approved_headcount' => $posData['headcount'],
                            'is_active' => true,
                        ],
                    );
            }
        }
    }
}
