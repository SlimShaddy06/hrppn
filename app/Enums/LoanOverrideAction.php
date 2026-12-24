<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum LoanOverrideAction: string implements HasColor, HasLabel
{
    case Normal = 'normal';
    case Skip = 'skip';
    case Override = 'override';
    case Settle = 'settle';

    public function getLabel(): string
    {
        return __("hrppn.enums.loan_override_action.{$this->value}");
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Normal => 'gray',
            self::Skip => 'warning',
            self::Override => 'info',
            self::Settle => 'success',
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
