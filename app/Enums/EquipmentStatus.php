<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum EquipmentStatus: string implements HasLabel
{
    case Assigned = 'assigned';
    case Returned = 'returned';
    case Damaged = 'damaged';
    case Lost = 'lost';

    public function getLabel(): string
    {
        return __("hrppn.enums.equipment_status.{$this->value}");
    }

    public function color(): string
    {
        return match ($this) {
            self::Assigned => 'success',
            self::Returned => 'gray',
            self::Damaged => 'warning',
            self::Lost => 'danger',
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
