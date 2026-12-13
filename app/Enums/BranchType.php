<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum BranchType: string implements HasLabel
{
    case PPN = 'PPN';
    case PPK = 'PPK';

    public function getLabel(): string
    {
        return __("hrppn.enums.branch_type.{$this->value}");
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
