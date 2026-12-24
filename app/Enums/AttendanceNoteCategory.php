<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum AttendanceNoteCategory: string implements HasColor, HasLabel
{
    case Late = 'late';
    case EarlyLeave = 'early_leave';
    case Outstation = 'outstation';
    case Overtime = 'overtime';
    case Meeting = 'meeting';
    case Medical = 'medical';
    case Leave = 'leave';
    case Other = 'other';

    public function getLabel(): string
    {
        return __("hrppn.enums.attendance_note_category.{$this->value}");
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Late => 'warning',
            self::EarlyLeave => 'warning',
            self::Outstation => 'info',
            self::Overtime => 'success',
            self::Meeting => 'primary',
            self::Medical => 'danger',
            self::Leave => 'info',
            self::Other => 'gray',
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
