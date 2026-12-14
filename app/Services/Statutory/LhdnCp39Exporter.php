<?php

declare(strict_types=1);

namespace App\Services\Statutory;

use App\Enums\EmploymentStatus;
use App\Enums\PayrollStatus;
use App\Models\Branch;
use App\Models\Employment;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Support\MalaysianIcParser;

class LhdnCp39Exporter
{
    /**
     * Generate LHDN CP39 / e-PCB text export for a monthly payroll run.
     */
    public function exportCp39Text(PayrollRun $run): string
    {
        $run->loadMissing('branch');
        $employerNo = (string) ($run->branch->lhdn_employer_no ?? 'E0000000000');
        $period = sprintf('%04d%02d', $run->year, $run->month);

        /** @var list<PayrollItem> $items */
        $items = $run->items()
            ->withoutGlobalScope('branch')
            ->with('employee')
            ->where(function ($q): void {
                $q->where('pcb_sen', '>', 0)
                    ->orWhere('zakat_sen', '>', 0);
            })
            ->orderBy('staff_no')
            ->get()
            ->all();

        $lines = [
            implode('|', [
                'EMPLOYER_E_NO',
                'PERIOD_YYYYMM',
                'TAX_NO',
                'IC_NO',
                'EMPLOYEE_NAME',
                'GROSS_REMUNERATION_RM',
                'PCB_RM',
                'ZAKAT_RM',
            ]),
        ];

        foreach ($items as $item) {
            $ic = $item->employee->ic_no !== null
                ? MalaysianIcParser::normalize($item->employee->ic_no)
                : '';

            $lines[] = implode('|', [
                $employerNo,
                $period,
                (string) ($item->income_tax_no ?? $item->employee->income_tax_no ?? ''),
                $ic,
                strtoupper($item->employee_name),
                number_format($item->gross_salary_sen / 100, 2, '.', ''),
                number_format($item->pcb_sen / 100, 2, '.', ''),
                number_format($item->zakat_sen / 100, 2, '.', ''),
            ]);
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * Generate annual CP8D CSV listing all employees' annual remuneration for Borang E attachment.
     */
    public function exportCp8dCsv(Branch $branch, int $year): string
    {
        $items = PayrollItem::query()
            ->withoutGlobalScope('branch')
            ->with('employee')
            ->where('branch_id', $branch->getKey())
            ->whereHas('payrollRun', fn ($q) => $q->where('year', $year)->whereIn('status', [
                PayrollStatus::Approved->value,
                PayrollStatus::Locked->value,
            ]))
            ->get()
            ->groupBy('employee_id');

        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            return '';
        }

        fputcsv($handle, [
            'EMPLOYER_E_NO',
            'YEAR',
            'EMPLOYEE_NAME',
            'IC_NO',
            'TAX_NO',
            'GROSS_REMUNERATION_RM',
            'EPF_EMPLOYEE_RM',
            'SOCSO_EMPLOYEE_RM',
            'EIS_EMPLOYEE_RM',
            'PCB_RM',
            'ZAKAT_RM',
        ]);

        foreach ($items as $empItems) {
            /** @var PayrollItem $first */
            $first = $empItems->first();
            $ic = $first->employee->ic_no !== null
                ? MalaysianIcParser::normalize($first->employee->ic_no)
                : '';

            fputcsv($handle, [
                (string) ($branch->lhdn_employer_no ?? ''),
                (string) $year,
                strtoupper($first->employee_name),
                $ic,
                (string) ($first->income_tax_no ?? $first->employee->income_tax_no ?? ''),
                number_format(((int) $empItems->sum('gross_salary_sen')) / 100, 2, '.', ''),
                number_format(((int) $empItems->sum('epf_employee_sen')) / 100, 2, '.', ''),
                number_format(((int) $empItems->sum('socso_employee_sen')) / 100, 2, '.', ''),
                number_format(((int) $empItems->sum('eis_employee_sen')) / 100, 2, '.', ''),
                number_format(((int) $empItems->sum('pcb_sen')) / 100, 2, '.', ''),
                number_format(((int) $empItems->sum('zakat_sen')) / 100, 2, '.', ''),
            ]);
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    /**
     * Generate CP22 (New Hire) or CP22A (Cessation/Termination) CSV for LHDN notification.
     */
    public function exportCp22Csv(Branch $branch, int $year, bool $cessation = false): string
    {
        $query = Employment::query()
            ->withoutGlobalScope('branch')
            ->with(['employee', 'position'])
            ->where('branch_id', $branch->getKey())
            ->where('is_archived', false);

        if ($cessation) {
            $query->where('status', EmploymentStatus::Terminated->value)
                ->whereYear('terminated_at', $year);
        } else {
            $query->whereYear('joined_at', $year);
        }

        /** @var list<Employment> $employments */
        $employments = $query->orderBy('staff_no')->get()->all();

        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            return '';
        }

        fputcsv($handle, [
            'FORM_TYPE',
            'EMPLOYER_E_NO',
            'STAFF_NO',
            'EMPLOYEE_NAME',
            'IC_NO',
            'TAX_NO',
            'POSITION',
            'JOINED_AT',
            'TERMINATED_AT',
            'BASIC_SALARY_RM',
        ]);

        foreach ($employments as $emp) {
            $ic = $emp->employee->ic_no !== null
                ? MalaysianIcParser::normalize($emp->employee->ic_no)
                : '';

            fputcsv($handle, [
                $cessation ? 'CP22A' : 'CP22',
                (string) ($branch->lhdn_employer_no ?? ''),
                $emp->staff_no,
                strtoupper($emp->employee->full_name),
                $ic,
                (string) ($emp->employee->income_tax_no ?? ''),
                (string) ($emp->position->localized_name ?? ''),
                $emp->joined_at->format('d/m/Y'),
                $emp->terminated_at?->format('d/m/Y') ?? '',
                number_format($emp->current_basic_salary_sen / 100, 2, '.', ''),
            ]);
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }
}
