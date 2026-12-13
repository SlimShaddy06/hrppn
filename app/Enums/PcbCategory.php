<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum PcbCategory: string implements HasLabel
{
    case Single = 'single';
    case MarriedSpouseNotWorking = 'married_spouse_not_working';
    case MarriedSpouseWorking = 'married_spouse_working';

    public function getLabel(): string
    {
        return __("hrppn.enums.pcb_category.{$this->value}");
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
