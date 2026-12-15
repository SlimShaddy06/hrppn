<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum DisciplinarySeverity: string implements HasLabel
{
    case Minor = 'minor';
    case Moderate = 'moderate';
    case Major = 'major';
    case Critical = 'critical';

    public function getLabel(): string
    {
        return __("hrppn.enums.disciplinary_severity.{$this->value}");
    }

    public function color(): string
    {
        return match ($this) {
            self::Minor => 'gray',
            self::Moderate => 'warning',
            self::Major => 'danger',
            self::Critical => 'danger',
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
