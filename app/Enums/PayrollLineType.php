<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum PayrollLineType: string implements HasLabel
{
    case Earning = 'earning';
    case Deduction = 'deduction';
    case Employer = 'employer';

    public function getLabel(): string
    {
        return __("hrppn.enums.payroll_line_type.{$this->value}");
    }
}
