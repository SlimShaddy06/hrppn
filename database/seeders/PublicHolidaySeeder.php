<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\PublicHoliday;
use Illuminate\Database\Seeder;

class PublicHolidaySeeder extends Seeder
{
    public function run(): void
    {
        $years = [(int) now()->year, (int) now()->year + 1];

        foreach ($years as $year) {
            $holidays = [
                ["{$year}-01-01", 'Tahun Baru', 'New Year\'s Day', 'MY'],
                ["{$year}-02-01", 'Hari Wilayah / Cuti Umum Contoh', 'Federal Territory / Sample Holiday', 'MY'],
                ["{$year}-03-04", 'Hari Ulang Tahun Pertabalan Sultan Terengganu', 'Installation of Sultan of Terengganu', 'TRG'],
                ["{$year}-04-26", 'Hari Keputeraan Sultan Terengganu', 'Birthday of Sultan of Terengganu', 'TRG'],
                ["{$year}-05-01", 'Hari Pekerja', 'Labour Day', 'MY'],
                ["{$year}-05-22", 'Hari Wesak', 'Vesak Day', 'MY'],
                ["{$year}-06-02", 'Hari Keputeraan YDP Agong', 'Yang di-Pertuan Agong\'s Birthday', 'MY'],
                ["{$year}-08-31", 'Hari Kebangsaan', 'National Day', 'MY'],
                ["{$year}-09-16", 'Hari Malaysia', 'Malaysia Day', 'MY'],
                ["{$year}-12-25", 'Hari Krismas', 'Christmas Day', 'MY'],
            ];

            foreach ($holidays as [$date, $nameMs, $nameEn, $stateCode]) {
                PublicHoliday::query()->updateOrCreate(
                    [
                        'branch_id' => null,
                        'date' => $date,
                        'name_en' => $nameEn,
                    ],
                    [
                        'state_code' => $stateCode,
                        'name_ms' => $nameMs,
                        'is_recurring' => true,
                        'is_active' => true,
                    ],
                );
            }
        }
    }
}
