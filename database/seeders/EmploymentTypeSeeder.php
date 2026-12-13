<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\EmploymentType;
use Illuminate\Database\Seeder;

class EmploymentTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            [
                'code' => 'PERMANENT',
                'name_ms' => 'Tetap',
                'name_en' => 'Permanent',
                'is_epf_eligible' => true,
                'is_socso_eligible' => true,
                'is_eis_eligible' => true,
                'is_leave_eligible' => true,
                'is_allowance_eligible' => true,
            ],
            [
                'code' => 'PROBATION',
                'name_ms' => 'Percubaan',
                'name_en' => 'Probation',
                'is_epf_eligible' => true,
                'is_socso_eligible' => true,
                'is_eis_eligible' => true,
                'is_leave_eligible' => true,
                'is_allowance_eligible' => true,
            ],
            [
                'code' => 'CONTRACT',
                'name_ms' => 'Kontrak',
                'name_en' => 'Contract',
                'is_epf_eligible' => true,
                'is_socso_eligible' => true,
                'is_eis_eligible' => true,
                'is_leave_eligible' => true,
                'is_allowance_eligible' => true,
            ],
            [
                'code' => 'TEMPORARY',
                'name_ms' => 'Sementara',
                'name_en' => 'Temporary',
                'is_epf_eligible' => true,
                'is_socso_eligible' => true,
                'is_eis_eligible' => true,
                'is_leave_eligible' => false,
                'is_allowance_eligible' => false,
            ],
            [
                'code' => 'PART_TIME',
                'name_ms' => 'Sambilan Harian',
                'name_en' => 'Part-Time Daily',
                'is_epf_eligible' => true,
                'is_socso_eligible' => true,
                'is_eis_eligible' => true,
                'is_leave_eligible' => false,
                'is_allowance_eligible' => false,
            ],
            [
                'code' => 'INTERN',
                'name_ms' => 'Pelatih / Latihan Industri',
                'name_en' => 'Intern / Industrial Trainee',
                'is_epf_eligible' => false,
                'is_socso_eligible' => false,
                'is_eis_eligible' => false,
                'is_leave_eligible' => false,
                'is_allowance_eligible' => true,
            ],
            [
                'code' => 'SECONDMENT',
                'name_ms' => 'Pinjaman',
                'name_en' => 'Secondment',
                'is_epf_eligible' => false,
                'is_socso_eligible' => false,
                'is_eis_eligible' => false,
                'is_leave_eligible' => true,
                'is_allowance_eligible' => true,
            ],
        ];

        foreach ($types as $type) {
            EmploymentType::query()->updateOrCreate(
                ['code' => $type['code']],
                $type + ['is_active' => true],
            );
        }
    }
}
