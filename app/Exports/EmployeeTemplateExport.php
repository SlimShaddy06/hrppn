<?php

declare(strict_types=1);

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

class EmployeeTemplateExport implements FromArray, ShouldAutoSize, WithHeadings
{
    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return [
            'full_name',
            'ic_no',
            'passport_no',
            'staff_no',
            'employment_type_code',
            'department_code',
            'position_code',
            'joined_at',
            'basic_salary_rm',
            'phone',
            'personal_email',
            'marital_status',
            'epf_no',
            'socso_no',
            'income_tax_no',
            'bank_name',
            'bank_account_no',
        ];
    }

    /**
     * @return array<int, array<int, string|int|float>>
     */
    public function array(): array
    {
        return [
            [
                'Ahmad bin Abdullah',
                '900512-11-5123',
                '',
                '',
                'PERMANENT',
                'ADM',
                'CLK',
                '2026-01-15',
                '2500.00',
                '019-9001122',
                'ahmad@contoh.my',
                'married',
                '12345678',
                '900512115123',
                'SG123456780',
                'Bank Islam',
                '13017020123456',
            ],
        ];
    }
}
