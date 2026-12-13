<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum TerengganuDistrict: string implements HasLabel
{
    case Besut = 'besut';
    case Setiu = 'setiu';
    case KualaNerus = 'kuala_nerus';
    case KualaTerengganu = 'kuala_terengganu';
    case Marang = 'marang';
    case HuluTerengganu = 'hulu_terengganu';
    case Dungun = 'dungun';
    case Kemaman = 'kemaman';

    public function getLabel(): string
    {
        return __("hrppn.enums.district.{$this->value}");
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
