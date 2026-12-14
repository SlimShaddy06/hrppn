<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            BranchSeeder::class,
            RoleAndPermissionSeeder::class,
            UserSeeder::class,
            SettingSeeder::class,
            EmploymentTypeSeeder::class,
            OrganizationSeeder::class,
            EmployeeSeeder::class,
            PublicHolidaySeeder::class,
            LeaveSeeder::class,
            StatutoryRateSeeder::class,
            AllowanceAndDeductionSeeder::class,
            ClaimTypeSeeder::class,
            LetterTemplateSeeder::class,
        ]);
    }
}
