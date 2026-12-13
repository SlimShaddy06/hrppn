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
            value: 'Pertubuhan Peladang Negeri Terengganu (PPNT)',
            branchId: null,
            type: 'string',
            descriptionMs: 'Nama rasmi organisasi induk.',
            descriptionEn: 'Official parent organization name.',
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
