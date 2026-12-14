<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum CalculationType: string implements HasLabel
{
    case Fixed = 'fixed';
    case PercentOfBasic = 'percent_of_basic';

    public function getLabel(): string
    {
        return __("hrppn.enums.calculation_type.{$this->value}");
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
