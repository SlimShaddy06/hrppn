<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum EquipmentCategory: string implements HasLabel
{
    case Laptop = 'laptop';
    case Desktop = 'desktop';
    case Mobile = 'mobile';
    case AccessCard = 'access_card';
    case Vehicle = 'vehicle';
    case Uniform = 'uniform';
    case Other = 'other';

    public function getLabel(): string
    {
        return __("hrppn.enums.equipment_category.{$this->value}");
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
