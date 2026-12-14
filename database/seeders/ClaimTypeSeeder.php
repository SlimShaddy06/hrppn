<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\ClaimType;
use App\Support\BranchContext;
use Illuminate\Database\Seeder;

class ClaimTypeSeeder extends Seeder
{
    public function run(): void
    {
        $branches = Branch::query()->where('is_active', true)->get();

        foreach ($branches as $branch) {
            app(BranchContext::class)->setBranch($branch);

            ClaimType::query()->updateOrCreate(
                ['branch_id' => $branch->getKey(), 'code' => 'MILEAGE'],
                [
                    'name_ms' => 'Perjalanan / Mileage',
                    'name_en' => 'Mileage / Travel',
                    'is_mileage' => true,
                    'mileage_tiers' => [
                        ['up_to_km' => 500, 'rate_sen' => 85],
                        ['up_to_km' => null, 'rate_sen' => 65],
                    ],
                    'annual_limit_sen' => 0,
                    'requires_receipt' => false,
                    'is_active' => true,
                ],
            );

            ClaimType::query()->updateOrCreate(
                ['branch_id' => $branch->getKey(), 'code' => 'MEAL'],
                [
                    'name_ms' => 'Elaun Makan Tugas Rasmi',
                    'name_en' => 'Official Meal Allowance',
                    'is_mileage' => false,
                    'annual_limit_sen' => 0,
                    'requires_receipt' => true,
                    'is_active' => true,
                ],
            );

            ClaimType::query()->updateOrCreate(
                ['branch_id' => $branch->getKey(), 'code' => 'LODGING'],
                [
                    'name_ms' => 'Penginapan / Hotel',
                    'name_en' => 'Accommodation / Lodging',
                    'is_mileage' => false,
                    'annual_limit_sen' => 0,
                    'requires_receipt' => true,
                    'is_active' => true,
                ],
            );

            ClaimType::query()->updateOrCreate(
                ['branch_id' => $branch->getKey(), 'code' => 'MEDICAL'],
                [
                    'name_ms' => 'Tuntutan Perubatan',
                    'name_en' => 'Medical Claim',
                    'is_mileage' => false,
                    'annual_limit_sen' => 150000, // RM 1,500/tahun
                    'requires_receipt' => true,
                    'is_active' => true,
                ],
            );
        }

        app(BranchContext::class)->clear();
    }
}
