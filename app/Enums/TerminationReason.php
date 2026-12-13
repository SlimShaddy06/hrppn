<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum TerminationReason: string implements HasLabel
{
    case Retired = 'retired';
    case Resigned = 'resigned';
    case ContractEnded = 'contract_ended';
    case Dismissed = 'dismissed';
    case Deceased = 'deceased';

    public function getLabel(): string
    {
        return __("hrppn.enums.termination_reason.{$this->value}");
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
