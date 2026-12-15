<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum TrainingType: string implements HasLabel
{
    case Internal = 'internal';
    case External = 'external';
    case Certification = 'certification';
    case Seminar = 'seminar';
    case Workshop = 'workshop';

    public function getLabel(): string
    {
        return __("hrppn.enums.training_type.{$this->value}");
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
