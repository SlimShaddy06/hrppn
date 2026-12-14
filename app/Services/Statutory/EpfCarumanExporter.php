<?php

declare(strict_types=1);

namespace App\Services\Statutory;

use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Support\MalaysianIcParser;

class EpfCarumanExporter
{
    /**
     * Generate KWSP e-Caruman / Borang A CSV content for i-Akaun Majikan.
     */
    public function exportCsv(PayrollRun $run): string
    {
        $run->loadMissing('branch');
        $employerNo = preg_replace('/\D+/', '', (string) ($run->branch->epf_employer_no ?? '')) ?: '00000000';
        $monthYear = sprintf('%02d%04d', $run->month, $run->year);

        /** @var list<PayrollItem> $items */
        $items = $run->items()
            ->withoutGlobalScope('branch')
            ->with('employee')
            ->where(function ($q): void {
                $q->where('epf_employee_sen', '>', 0)
                    ->orWhere('epf_employer_sen', '>', 0);
            })
            ->orderBy('staff_no')
            ->get()
            ->all();

        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            return '';
        }

        fputcsv($handle, [
            'EPF_EMPLOYER_NO',
            'CONTRIBUTION_MONTH',
            'EPF_MEMBER_NO',
            'IC_NO',
            'STAFF_NO',
            'EMPLOYEE_NAME',
            'WAGES_RM',
            'EMPLOYER_CONTRIBUTION_RM',
            'EMPLOYEE_CONTRIBUTION_RM',
        ]);

        foreach ($items as $item) {
            $ic = $item->employee->ic_no !== null
                ? MalaysianIcParser::normalize($item->employee->ic_no)
                : '';

            fputcsv($handle, [
                $employerNo,
                $monthYear,
                (string) ($item->epf_no ?? $item->employee->epf_no ?? ''),
                $ic,
                $item->staff_no,
                strtoupper($item->employee_name),
                number_format($item->gross_salary_sen / 100, 2, '.', ''),
                number_format($item->epf_employer_sen / 100, 2, '.', ''),
                number_format($item->epf_employee_sen / 100, 2, '.', ''),
            ]);
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }
}
