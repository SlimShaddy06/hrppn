<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum PayrollRunType: string implements HasColor, HasLabel
{
    case Regular = 'regular';
    case Bonus = 'bonus';
    case FinalPay = 'final_pay';
    case Arrears = 'arrears';

    public function getLabel(): string
    {
        return __("hrppn.enums.payroll_run_type.{$this->value}");
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Regular => 'primary',
            self::Bonus => 'success',
            self::FinalPay => 'warning',
            self::Arrears => 'info',
        };
    }

    public function isOffCycle(): bool
    {
        return $this !== self::Regular;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $case): array => [$case->value => $case->getLabel()])
            ->all();
    }
}
