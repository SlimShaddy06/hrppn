<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\LeavePolicy;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Auth\Access\HandlesAuthorization;

class LeavePolicyPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:LeavePolicy');
    }

    public function view(User $user, LeavePolicy $leavePolicy): bool
    {
        return $user->can('View:LeavePolicy') && $this->sameBranch($user, $leavePolicy->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->can('Create:LeavePolicy');
    }

    public function update(User $user, LeavePolicy $leavePolicy): bool
    {
        return $user->can('Update:LeavePolicy') && $this->sameBranch($user, $leavePolicy->branch_id);
    }

    public function delete(User $user, LeavePolicy $leavePolicy): bool
    {
        return $user->can('Delete:LeavePolicy') && $this->sameBranch($user, $leavePolicy->branch_id);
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
