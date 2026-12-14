<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Grade;
use App\Models\Position;
use App\Models\Unit;
use Illuminate\Database\Seeder;

class OrganizationSeeder extends Seeder
{
    public function run(): void
    {
        $branches = Branch::query()->get();

        foreach ($branches as $branch) {
            if ($branch->code === 'PPN') {
                $this->seedPpnOrganization($branch);

                continue;
            }

            $this->seedPpkOrganization($branch);
        }
    }

    private function seedPpnOrganization(Branch $branch): void
    {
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

        $departmentMeta = [
            'Bahagian Dasar & Perancangan' => ['code' => 'BDP', 'name_en' => 'Policy & Planning Division'],
            'Bahagian Kejuruteraan' => ['code' => 'BKE', 'name_en' => 'Engineering Division'],
            'Bahagian Kewangan' => ['code' => 'BKW', 'name_en' => 'Finance Division'],
            'Bahagian Khidmat Pengurusan' => ['code' => 'BKP', 'name_en' => 'Management Services Division'],
            'Bahagian Pengurusan Maklumat' => ['code' => 'BPM', 'name_en' => 'Information Management Division'],
            'Bahagian Sumber Manusia' => ['code' => 'BSM', 'name_en' => 'Human Resource Division'],
            'Pejabat Pengarah' => ['code' => 'PPR', 'name_en' => "Director's Office"],
            'Pejabat Timbalan Pengarah' => ['code' => 'PTP', 'name_en' => "Deputy Director's Office"],
            'Unit Audit Dalam' => ['code' => 'UAD', 'name_en' => 'Internal Audit Unit'],
            'Unit Integriti & Undang-Undang' => ['code' => 'UIU', 'name_en' => 'Integrity & Legal Unit'],
            'Unit Komunikasi Korporat' => ['code' => 'UKK', 'name_en' => 'Corporate Communications Unit'],
        ];

        $gradeCodes = collect($ppnStaff)
            ->pluck('grade')
            ->unique()
            ->sort()
            ->values();

        /** @var array<string, Grade> $gradeMap */
        $gradeMap = [];
        foreach ($gradeCodes as $index => $gradeCode) {
            [$minSen, $maxSen, $kgtSen] = $this->salaryBandForGrade((string) $gradeCode);

            /** @var Grade $grade */
            $grade = Grade::query()->updateOrCreate(
                ['code' => (string) $gradeCode],
                [
                    'name_ms' => 'Gred '.$gradeCode,
                    'name_en' => 'Grade '.$gradeCode,
                    'min_salary_sen' => $minSen,
                    'max_salary_sen' => $maxSen,
                    'kgt_sen' => $kgtSen,
                    'sort_order' => $index + 1,
                    'is_active' => true,
                ],
            );

            $gradeMap[(string) $gradeCode] = $grade;
        }

        /** @var array<string, Department> $deptMap */
        $deptMap = [];
        foreach ($departmentMeta as $nameMs => $meta) {
            /** @var Department $dept */
            $dept = Department::query()
                ->withoutGlobalScope('branch')
                ->updateOrCreate(
                    ['branch_id' => $branch->getKey(), 'code' => $meta['code']],
                    [
                        'branch_id' => $branch->getKey(),
                        'code' => $meta['code'],
                        'name_ms' => $nameMs,
                        'name_en' => $meta['name_en'],
                        'is_active' => true,
                    ],
                );

            $deptMap[$nameMs] = $dept;

            Unit::query()
                ->withoutGlobalScope('branch')
                ->updateOrCreate(
                    [
                        'branch_id' => $branch->getKey(),
                        'department_id' => $dept->getKey(),
                        'code' => $meta['code'].'-U01',
                    ],
                    [
                        'branch_id' => $branch->getKey(),
                        'department_id' => $dept->getKey(),
                        'code' => $meta['code'].'-U01',
                        'name_ms' => 'Unit Operasi '.$nameMs,
                        'name_en' => $meta['name_en'].' Operations Unit',
                        'is_active' => true,
                    ],
                );
        }

        /** @var array<string, array{dept: string, position: string, grade: string, count: int}> $positionGroups */
        $positionGroups = [];
        foreach ($ppnStaff as $row) {
            $key = $row['department'].'||'.$row['position'].'||'.$row['grade'];
            if (! isset($positionGroups[$key])) {
                $positionGroups[$key] = [
                    'dept' => $row['department'],
                    'position' => $row['position'],
                    'grade' => $row['grade'],
                    'count' => 0,
                ];
            }
            $positionGroups[$key]['count']++;
        }

        ksort($positionGroups);

        /** @var array<string, int> $deptSeq */
        $deptSeq = [];
        foreach ($positionGroups as $group) {
            $dept = $deptMap[$group['dept']];
            $deptCode = $dept->code;
            $deptSeq[$deptCode] = ($deptSeq[$deptCode] ?? 0) + 1;

            $posCode = sprintf('%s-%02d-%s', $deptCode, $deptSeq[$deptCode], $group['grade']);

            Position::query()
                ->withoutGlobalScope('branch')
                ->updateOrCreate(
                    ['branch_id' => $branch->getKey(), 'code' => $posCode],
                    [
                        'branch_id' => $branch->getKey(),
                        'department_id' => $dept->getKey(),
                        'grade_id' => $gradeMap[$group['grade']]->getKey(),
                        'code' => $posCode,
                        'name_ms' => $group['position'],
                        'name_en' => $group['position'],
                        'approved_headcount' => $group['count'],
                        'is_active' => true,
                    ],
                );
        }
    }

    private function seedPpkOrganization(Branch $branch): void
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

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private function salaryBandForGrade(string $gradeCode): array
    {
        preg_match('/(\d+)/', $gradeCode, $matches);
        $level = (int) ($matches[1] ?? 19);

        return match (true) {
            $level >= 48 => [580000, 1200000, 27000],
            $level >= 41 => [350000, 960000, 22500],
            $level >= 29 => [240000, 620000, 14500],
            $level >= 19 => [170000, 420000, 10000],
            default => [150000, 320000, 8000],
        };
    }
}
