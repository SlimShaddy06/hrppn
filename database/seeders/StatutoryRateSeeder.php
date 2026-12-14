<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\StatutoryRateRow;
use App\Models\StatutoryRateTable;
use Illuminate\Database\Seeder;

class StatutoryRateSeeder extends Seeder
{
    public function run(): void
    {
        $effectiveFrom = '2024-10-01';

        // 1. EPF / KWSP
        /** @var StatutoryRateTable $epf */
        $epf = StatutoryRateTable::query()->updateOrCreate(
            ['code' => 'EPF', 'effective_from' => $effectiveFrom],
            [
                'name' => 'Jadual Ketiga Akta KWSP (Semasa)',
                'is_active' => true,
                'notes' => '11% pekerja; 13% majikan (<= RM 5,000) / 12% majikan (> RM 5,000). Umur 60+: 0% pekerja, 4% majikan.',
            ],
        );
        $epf->rows()->delete();
        $epf->rows()->createMany([
            [
                'category' => 'standard',
                'min_salary_sen' => 100,
                'max_salary_sen' => 500000,
                'employee_rate_bps' => 1100,
                'employer_rate_bps' => 1300,
            ],
            [
                'category' => 'standard',
                'min_salary_sen' => 500001,
                'max_salary_sen' => null,
                'employee_rate_bps' => 1100,
                'employer_rate_bps' => 1200,
            ],
            [
                'category' => 'above_60',
                'min_salary_sen' => 100,
                'max_salary_sen' => null,
                'employee_rate_bps' => 0,
                'employer_rate_bps' => 400,
            ],
        ]);

        // 2. SOCSO / PERKESO (RM 100 steps up to RM 6,000 ceiling)
        /** @var StatutoryRateTable $socso */
        $socso = StatutoryRateTable::query()->updateOrCreate(
            ['code' => 'SOCSO', 'effective_from' => $effectiveFrom],
            [
                'name' => 'Jadual Caruman PERKESO (Siling RM 6,000)',
                'is_active' => true,
                'notes' => 'Kategori 1 (< 60 tahun): Pekerja ~0.5% + Majikan ~1.75%. Kategori 2 (60+ tahun): Majikan ~1.25% sahaja.',
            ],
        );
        $socso->rows()->delete();

        $socsoRows = [];
        for ($rm = 0; $rm < 6000; $rm += 100) {
            $minSen = $rm === 0 ? 100 : ($rm * 100) + 1;
            $maxSen = ($rm + 100) * 100;
            $midpointSen = (int) (($rm + 50) * 100);
            $eeFixed = (int) (round(($midpointSen * 0.005) / 5) * 5);
            $erFixed = (int) (round(($midpointSen * 0.0175) / 5) * 5);
            $erCat2 = (int) (round(($midpointSen * 0.0125) / 5) * 5);

            $socsoRows[] = [
                'category' => 'standard',
                'min_salary_sen' => $minSen,
                'max_salary_sen' => $maxSen,
                'employee_fixed_sen' => $eeFixed,
                'employer_fixed_sen' => $erFixed,
            ];
            $socsoRows[] = [
                'category' => 'above_60',
                'min_salary_sen' => $minSen,
                'max_salary_sen' => $maxSen,
                'employee_fixed_sen' => 0,
                'employer_fixed_sen' => $erCat2,
            ];
        }
        // Top ceiling bracket > RM 6,000 (capped at RM 6,000 wage ceiling)
        $socsoRows[] = [
            'category' => 'standard',
            'min_salary_sen' => 600001,
            'max_salary_sen' => null,
            'employee_fixed_sen' => 2975,
            'employer_fixed_sen' => 10415,
        ];
        $socsoRows[] = [
            'category' => 'above_60',
            'min_salary_sen' => 600001,
            'max_salary_sen' => null,
            'employee_fixed_sen' => 0,
            'employer_fixed_sen' => 7440,
        ];
        foreach (array_chunk($socsoRows, 50) as $chunk) {
            $socso->rows()->createMany($chunk);
        }

        // 3. EIS / SIP (0.2% employee, 0.2% employer, ceiling RM 6,000)
        /** @var StatutoryRateTable $eis */
        $eis = StatutoryRateTable::query()->updateOrCreate(
            ['code' => 'EIS', 'effective_from' => $effectiveFrom],
            [
                'name' => 'Jadual Caruman SIP / EIS (Siling RM 6,000)',
                'is_active' => true,
                'notes' => '0.2% pekerja dan 0.2% majikan sehingga siling gaji RM 6,000.',
            ],
        );
        $eis->rows()->delete();

        $eisRows = [];
        for ($rm = 0; $rm < 6000; $rm += 100) {
            $minSen = $rm === 0 ? 100 : ($rm * 100) + 1;
            $maxSen = ($rm + 100) * 100;
            $midpointSen = (int) (($rm + 50) * 100);
            $fixed = (int) (round(($midpointSen * 0.002) / 5) * 5);

            $eisRows[] = [
                'category' => 'standard',
                'min_salary_sen' => $minSen,
                'max_salary_sen' => $maxSen,
                'employee_fixed_sen' => $fixed,
                'employer_fixed_sen' => $fixed,
            ];
        }
        $eisRows[] = [
            'category' => 'standard',
            'min_salary_sen' => 600001,
            'max_salary_sen' => null,
            'employee_fixed_sen' => 1190,
            'employer_fixed_sen' => 1190,
        ];
        foreach (array_chunk($eisRows, 50) as $chunk) {
            $eis->rows()->createMany($chunk);
        }

        unset($chunk);
        // Ensure StatutoryRateRow class is referenced cleanly
        StatutoryRateRow::query()->count();
    }
}
