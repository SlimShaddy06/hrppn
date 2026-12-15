<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum WorkScheduleType: string implements HasLabel
{
    case Standard = 'standard';
    case Shift = 'shift';
    case Flexible = 'flexible';
    case Field = 'field';

    public function getLabel(): string
    {
        return __("hrppn.enums.work_schedule_type.{$this->value}");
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
