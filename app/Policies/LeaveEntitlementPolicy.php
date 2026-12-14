<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\SystemRole;
use App\Models\LeaveEntitlement;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Auth\Access\HandlesAuthorization;

class LeaveEntitlementPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:LeaveEntitlement');
    }

    public function view(User $user, LeaveEntitlement $entitlement): bool
    {
        if (! $user->can('View:LeaveEntitlement')) {
            return false;
        }

        $entitlement->loadMissing('employment.employee');

        if ($entitlement->employment->employee->user_id === $user->getKey()) {
            return true;
        }

        if ($user->isSuperAdmin() || $user->hasRole([SystemRole::HrPpn->value, SystemRole::BranchAdmin->value])) {
            return $this->sameBranch($user, $entitlement->branch_id);
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->can('Create:LeaveEntitlement');
    }

    public function update(User $user, LeaveEntitlement $entitlement): bool
    {
        return $user->can('Update:LeaveEntitlement') && $this->sameBranch($user, $entitlement->branch_id);
    }

    public function adjust(User $user, LeaveEntitlement $entitlement): bool
    {
        return $user->can('Adjust:LeaveEntitlement') && $this->sameBranch($user, $entitlement->branch_id);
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
