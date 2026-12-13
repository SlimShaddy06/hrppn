<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ServiceEventType: string implements HasLabel
{
    case Appointment = 'appointment';
    case Confirmation = 'confirmation';
    case ProbationExtension = 'probation_extension';
    case Promotion = 'promotion';
    case Acting = 'acting';
    case AnnualIncrement = 'annual_increment';
    case UnitTransfer = 'unit_transfer';
    case BranchTransfer = 'branch_transfer';
    case ContractRenewal = 'contract_renewal';
    case Disciplinary = 'disciplinary';
    case Termination = 'termination';

    public function getLabel(): string
    {
        return __("hrppn.enums.service_event_type.{$this->value}");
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
