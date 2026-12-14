<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\SystemRole;
use App\Models\PayrollItem;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Auth\Access\HandlesAuthorization;

class PayrollItemPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:PayrollItem');
    }

    public function view(User $user, PayrollItem $payrollItem): bool
    {
        if (! $user->can('View:PayrollItem')) {
            return false;
        }

        $payrollItem->loadMissing(['payrollRun', 'employee']);

        $isOwner = $payrollItem->employee->user_id === $user->getKey();

        if ($isOwner && $payrollItem->payrollRun->isPublishedToStaff()) {
            return true;
        }

        if ($user->isSuperAdmin() || $user->hasRole(SystemRole::HrPpn->value) || $user->hasRole(SystemRole::BranchAdmin->value)) {
            return $this->sameBranch($user, $payrollItem->branch_id);
        }

        return false;
    }

    protected function sameBranch(User $user, int $branchId): bool
    {
        $active = app(BranchContext::class)->id();

        if ($active !== null) {
            return $active === $branchId;
        }

        return $user->isSuperAdmin() || $user->branches()->whereKey($branchId)->exists();
    }
}
