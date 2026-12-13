<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum SalaryChangeReason: string implements HasLabel
{
    case Appointment = 'appointment';
    case AnnualIncrement = 'annual_increment';
    case Promotion = 'promotion';
    case Adjustment = 'adjustment';
    case Other = 'other';

    public function getLabel(): string
    {
        return __("hrppn.enums.salary_change_reason.{$this->value}");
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
