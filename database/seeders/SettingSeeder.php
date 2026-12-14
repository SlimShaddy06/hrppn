<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Branch;
use App\Services\SettingsService;
use Illuminate\Database\Seeder;

class SettingSeeder extends Seeder
{
    public function run(): void
    {
        $service = app(SettingsService::class);

        // Global system settings
        $service->set(
            group: 'security',
            key: 'session_timeout_minutes',
            value: 30,
            branchId: null,
            type: 'integer',
            descriptionMs: 'Had masa tidak aktif sebelum pengguna dilog keluar secara automatik (minit).',
            descriptionEn: 'Inactivity timeout before automatic user logout (minutes).',
        );

        $service->set(
            group: 'general',
            key: 'organization_name',
            value: 'Pertubuhan Peladang Negeri Terengganu (PPN)',
            branchId: null,
            type: 'string',
            descriptionMs: 'Nama rasmi organisasi induk.',
            descriptionEn: 'Official parent organization name.',
        );

        // Payroll defaults (global, overridable per branch)
        $service->set(
            group: 'payroll',
            key: 'minimum_wage_sen',
            value: 170000,
            branchId: null,
            type: 'integer',
            descriptionMs: 'Kadar gaji minimum semasa dalam sen (RM 1,700.00 = 170000).',
            descriptionEn: 'Current statutory minimum wage in sen (RM 1,700.00 = 170000).',
        );

        $service->set(
            group: 'payroll',
            key: 'prorate_method',
            value: 'calendar_days',
            branchId: null,
            type: 'string',
            descriptionMs: 'Kaedah pro-rata gaji (calendar_days / working_days / fixed_26).',
            descriptionEn: 'Salary prorate calculation method (calendar_days / working_days / fixed_26).',
        );

        $service->set(
            group: 'payroll',
            key: 'ot_salary_cap_sen',
            value: 400000,
            branchId: null,
            type: 'integer',
            descriptionMs: 'Had gaji pokok kelayakan OT Akta Kerja 1955 dalam sen (0 = tiada had).',
            descriptionEn: 'Basic salary cap for Employment Act 1955 OT eligibility in sen (0 = no cap).',
        );

        $service->set(
            group: 'payroll',
            key: 'ot_rate_normal',
            value: '1.5',
            branchId: null,
            type: 'float',
            descriptionMs: 'Pengganda kadar OT hari bekerja biasa.',
            descriptionEn: 'Normal working day OT multiplier.',
        );

        $service->set(
            group: 'payroll',
            key: 'ot_rate_rest_day',
            value: '2.0',
            branchId: null,
            type: 'float',
            descriptionMs: 'Pengganda kadar OT hari rehat mingguan.',
            descriptionEn: 'Weekly rest day OT multiplier.',
        );

        $service->set(
            group: 'payroll',
            key: 'ot_rate_public_holiday',
            value: '3.0',
            branchId: null,
            type: 'float',
            descriptionMs: 'Pengganda kadar OT cuti umum.',
            descriptionEn: 'Public holiday OT multiplier.',
        );

        // Branch-level starter settings
        $branches = Branch::query()->get();
        foreach ($branches as $branch) {
            $service->set(
                group: 'organization',
                key: 'working_hours_per_day',
                value: 8,
                branchId: $branch->getKey(),
                type: 'integer',
                descriptionMs: 'Bilangan jam bekerja rasmi sehari bagi cawangan ini.',
                descriptionEn: 'Official working hours per day for this branch.',
            );

            $service->set(
                group: 'general',
                key: 'branch_display_tagline',
                value: $branch->name,
                branchId: $branch->getKey(),
                type: 'string',
                descriptionMs: 'Nama paparan cawangan pada dokumen rasmi.',
                descriptionEn: 'Branch display name on official documents.',
            );
        }
    }
}
