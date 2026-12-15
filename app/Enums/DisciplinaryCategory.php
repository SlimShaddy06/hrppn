<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum DisciplinaryCategory: string implements HasLabel
{
    case Attendance = 'attendance';
    case Conduct = 'conduct';
    case Performance = 'performance';
    case PolicyViolation = 'policy_violation';
    case Insubordination = 'insubordination';
    case Other = 'other';

    public function getLabel(): string
    {
        return __("hrppn.enums.disciplinary_category.{$this->value}");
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
