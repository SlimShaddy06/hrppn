<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Models\StatutoryRateRow;
use App\Models\StatutoryRateTable;
use Carbon\CarbonInterface;

class StatutoryLookupService
{
    public function findRow(string $code, string $category, int $wageSen, CarbonInterface $asOf): ?StatutoryRateRow
    {
        if ($wageSen <= 0) {
            return null;
        }

        $date = $asOf->toDateString();

        /** @var StatutoryRateTable|null $table */
        $table = StatutoryRateTable::query()
            ->where('code', $code)
            ->where('is_active', true)
            ->whereDate('effective_from', '<=', $date)
            ->where(function ($q) use ($date): void {
                $q->whereNull('effective_to')
                    ->orWhereDate('effective_to', '>=', $date);
            })
            ->latest('effective_from')
            ->first();

        if ($table === null) {
            return null;
        }

        return StatutoryRateRow::query()
            ->where('statutory_rate_table_id', $table->getKey())
            ->where('category', $category)
            ->where('min_salary_sen', '<=', $wageSen)
            ->where(function ($q) use ($wageSen): void {
                $q->whereNull('max_salary_sen')
                    ->orWhere('max_salary_sen', '>=', $wageSen);
            })
            ->orderByDesc('min_salary_sen')
            ->first();
    }
}
