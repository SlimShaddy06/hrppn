<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum OvertimeDayType: string implements HasColor, HasLabel
{
    case Normal = 'normal';
    case RestDay = 'rest_day';
    case PublicHoliday = 'public_holiday';

    public function getLabel(): string
    {
        return __("hrppn.enums.overtime_day_type.{$this->value}");
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Normal => 'info',
            self::RestDay => 'warning',
            self::PublicHoliday => 'danger',
        };
    }

    public function defaultMultiplier(): float
    {
        return match ($this) {
            self::Normal => 1.5,
            self::RestDay => 2.0,
            self::PublicHoliday => 3.0,
        };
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
