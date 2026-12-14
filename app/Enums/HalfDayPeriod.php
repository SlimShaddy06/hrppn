<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum HalfDayPeriod: string implements HasLabel
{
    case Morning = 'morning';
    case Afternoon = 'afternoon';

    public function getLabel(): string
    {
        return __("hrppn.enums.half_day_period.{$this->value}");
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
