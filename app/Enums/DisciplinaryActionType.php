<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum DisciplinaryActionType: string implements HasLabel
{
    case Counseling = 'counseling';
    case VerbalWarning = 'verbal_warning';
    case WrittenWarning = 'written_warning';
    case ShowCause = 'show_cause';
    case Suspension = 'suspension';
    case Demotion = 'demotion';
    case Termination = 'termination';

    public function getLabel(): string
    {
        return __("hrppn.enums.disciplinary_action_type.{$this->value}");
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
