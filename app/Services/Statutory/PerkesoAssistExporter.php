<?php

declare(strict_types=1);

namespace App\Services\Statutory;

use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Support\MalaysianIcParser;

class PerkesoAssistExporter
{
    /**
     * Generate PERKESO ASSIST text file (Borang 8A SOCSO + EIS).
     */
    public function exportAssistText(PayrollRun $run): string
    {
        $run->loadMissing('branch');
        $employerCode = (string) ($run->branch->socso_employer_no ?? 'SOCSO0000');
        $period = sprintf('%02d%04d', $run->month, $run->year);

        /** @var list<PayrollItem> $items */
        $items = $run->items()
            ->withoutGlobalScope('branch')
            ->with('employee')
            ->where(function ($q): void {
                $q->where('socso_employee_sen', '>', 0)
                    ->orWhere('socso_employer_sen', '>', 0)
                    ->orWhere('eis_employee_sen', '>', 0)
                    ->orWhere('eis_employer_sen', '>', 0);
            })
            ->orderBy('staff_no')
            ->get()
            ->all();

        $lines = [
            implode('|', [
                'EMPLOYER_CODE',
                'PERIOD_MMYYYY',
                'IC_NO',
                'SOCSO_NO',
                'EMPLOYEE_NAME',
                'WAGES_RM',
                'SOCSO_EE_RM',
                'SOCSO_ER_RM',
                'EIS_EE_RM',
                'EIS_ER_RM',
            ]),
        ];

        foreach ($items as $item) {
            $ic = $item->employee->ic_no !== null
                ? MalaysianIcParser::normalize($item->employee->ic_no)
                : '';

            $lines[] = implode('|', [
                $employerCode,
                $period,
                $ic,
                (string) ($item->socso_no ?? $item->employee->socso_no ?? ''),
                strtoupper($item->employee_name),
                number_format($item->gross_salary_sen / 100, 2, '.', ''),
                number_format($item->socso_employee_sen / 100, 2, '.', ''),
                number_format($item->socso_employer_sen / 100, 2, '.', ''),
                number_format($item->eis_employee_sen / 100, 2, '.', ''),
                number_format($item->eis_employer_sen / 100, 2, '.', ''),
            ]);
        }

        return implode("\n", $lines)."\n";
    }
}
