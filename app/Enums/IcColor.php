<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum IcColor: string implements HasLabel
{
    case Blue = 'blue';
    case Red = 'red';
    case Green = 'green';
    case Other = 'other';

    public function getLabel(): string
    {
        return __("hrppn.enums.ic_color.{$this->value}");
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
