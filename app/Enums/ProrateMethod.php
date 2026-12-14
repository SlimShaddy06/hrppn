<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ProrateMethod: string implements HasLabel
{
    case CalendarDays = 'calendar_days';
    case WorkingDays = 'working_days';
    case Fixed26 = 'fixed_26';

    public function getLabel(): string
    {
        return __("hrppn.enums.prorate_method.{$this->value}");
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
