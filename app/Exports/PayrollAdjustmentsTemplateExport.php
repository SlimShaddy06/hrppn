<?php

declare(strict_types=1);

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

class PayrollAdjustmentsTemplateExport implements FromArray, ShouldAutoSize, WithHeadings
{
    /**
     * @param  list<array<int, string|int|float>>  $prefilledRows
     */
    public function __construct(
        protected array $prefilledRows = [],
    ) {}

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return [
            'staff_no',
            'action_type',
            'code',
            'label_ms',
            'label_en',
            'amount_rm',
            'epf',
            'socso',
            'eis',
            'pcb',
            'notes',
        ];
    }

    /**
     * @return array<int, array<int, string|int|float>>
     */
    public function array(): array
    {
        if ($this->prefilledRows !== []) {
            return $this->prefilledRows;
        }

        return [
            [
                'PPN-0001',
                'earning',
                'BONUS',
                'Bonus Prestasi',
                'Performance Bonus',
                '500.00',
                '1',
                '0',
                '0',
                '1',
                'Contoh pendapatan tambahan',
            ],
            [
                'PPN-0002',
                'deduction',
                'ADVANCE',
                'Potongan Pendahuluan Gaji',
                'Salary Advance Recovery',
                '200.00',
                '0',
                '0',
                '0',
                '0',
                'Contoh potongan',
            ],
            [
                'PPN-0003',
                'basic_override',
                'BASIC',
                'Gaji Pokok Khas Bulan Ini',
                'Temporary Basic Override',
                '3200.00',
                '1',
                '1',
                '1',
                '1',
                'Gaji berbeza untuk bulan ini sahaja',
            ],
        ];
    }
}
