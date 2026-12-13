<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum SystemRole: string implements HasLabel
{
    case SuperAdmin = 'super_admin';
    case HrPpn = 'hr_ppn';
    case BranchAdmin = 'branch_admin';
    case PayrollOfficer = 'payroll_officer';
    case BranchApprover = 'branch_approver';
    case Supervisor = 'supervisor';
    case Staff = 'staff';
    case Auditor = 'auditor';

    public function getLabel(): string
    {
        return __("hrppn.enums.system_role.{$this->value}");
    }

    public function requiresTwoFactor(): bool
    {
        if (! config('hrppn.security.enforce_2fa', false)) {
            return false;
        }

        return in_array($this->value, config('hrppn.security.mandatory_2fa_roles', []), true);
    }

    public function isStateWide(): bool
    {
        return in_array($this, [self::SuperAdmin, self::HrPpn], true);
    }

    public function isReadOnly(): bool
    {
        return $this === self::Auditor;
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
