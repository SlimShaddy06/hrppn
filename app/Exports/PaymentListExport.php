<?php

declare(strict_types=1);

namespace App\Exports;

use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Support\MalaysianIcParser;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

class PaymentListExport implements FromArray, ShouldAutoSize, WithHeadings
{
    public function __construct(
        protected PayrollRun $run,
    ) {}

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return [
            __('hrppn.payslip.staff_no'),
            __('hrppn.payslip.name'),
            __('hrppn.payslip.ic_no'),
            __('hrppn.payslip.bank_name'),
            __('hrppn.payslip.bank_account'),
            __('hrppn.payslip.net_pay').' (RM)',
        ];
    }

    /**
     * @return array<int, array<int, string>>
     */
    public function array(): array
    {
        /** @var list<PayrollItem> $items */
        $items = $this->run->items()
            ->withoutGlobalScope('branch')
            ->with('employee')
            ->orderBy('staff_no')
            ->get()
            ->all();

        $rows = [];
        foreach ($items as $item) {
            $ic = $item->employee->ic_no !== null
                ? MalaysianIcParser::format($item->employee->ic_no)
                : '-';

            $rows[] = [
                $item->staff_no,
                $item->employee_name,
                $ic,
                (string) ($item->bank_name ?? $item->employee->bank_name ?? '-'),
                (string) ($item->employee->bank_account_no ?? '-'),
                number_format($item->net_salary_sen / 100, 2, '.', ''),
            ];
        }

        return $rows;
    }
}
