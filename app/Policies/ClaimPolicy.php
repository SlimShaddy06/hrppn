<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\ClaimStatus;
use App\Enums\SystemRole;
use App\Models\Claim;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Auth\Access\HandlesAuthorization;

class ClaimPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:Claim');
    }

    public function view(User $user, Claim $claim): bool
    {
        if (! $user->can('View:Claim')) {
            return false;
        }

        $claim->loadMissing('employee');
        if ($claim->employee->user_id === $user->getKey()) {
            return true;
        }

        if ($user->isSuperAdmin() || $user->hasRole([SystemRole::HrPpn->value, SystemRole::BranchAdmin->value])) {
            return $this->sameBranch($user, $claim->branch_id);
        }

        $claim->loadMissing('employment');

        return $this->sameBranch($user, $claim->branch_id) && $claim->employment->isSupervisedByUser($user);
    }

    public function create(User $user): bool
    {
        return $user->can('Create:Claim');
    }

    public function approve(User $user, Claim $claim): bool
    {
        if ($claim->status !== ClaimStatus::Pending || ! $this->sameBranch($user, $claim->branch_id)) {
            return false;
        }

        if ($user->can('Approve:Claim')) {
            return true;
        }

        $claim->loadMissing('employment');

        return $claim->employment->isSupervisedByUser($user);
    }

    public function delete(User $user, Claim $claim): bool
    {
        if ($claim->status !== ClaimStatus::Pending || $claim->payroll_run_id !== null) {
            return false;
        }

        $claim->loadMissing('employee');
        if ($claim->employee->user_id === $user->getKey() && $user->can('Delete:Claim')) {
            return true;
        }

        return $user->can('Delete:Claim') && $this->sameBranch($user, $claim->branch_id);
    }

    protected function sameBranch(User $user, int $branchId): bool
    {
        $active = app(BranchContext::class)->id();

        return $active !== null
            ? $active === $branchId
            : ($user->isSuperAdmin() || $user->branches()->whereKey($branchId)->exists());
    }
}
