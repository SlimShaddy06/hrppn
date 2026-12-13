<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum EmploymentStatus: string implements HasLabel
{
    case Active = 'active';
    case UnpaidLeave = 'unpaid_leave';
    case Suspended = 'suspended';
    case Terminated = 'terminated';
    case Transferred = 'transferred';

    public function getLabel(): string
    {
        return __("hrppn.enums.employment_status.{$this->value}");
    }

    public function color(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::UnpaidLeave, self::Suspended => 'warning',
            self::Terminated => 'danger',
            self::Transferred => 'info',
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
