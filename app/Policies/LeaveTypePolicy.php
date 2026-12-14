<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\LeaveType;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Auth\Access\HandlesAuthorization;

class LeaveTypePolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:LeaveType');
    }

    public function view(User $user, LeaveType $leaveType): bool
    {
        return $user->can('View:LeaveType') && $this->sameBranch($user, $leaveType->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->can('Create:LeaveType');
    }

    public function update(User $user, LeaveType $leaveType): bool
    {
        return $user->can('Update:LeaveType') && $this->sameBranch($user, $leaveType->branch_id);
    }

    public function delete(User $user, LeaveType $leaveType): bool
    {
        return $user->can('Delete:LeaveType') && $this->sameBranch($user, $leaveType->branch_id);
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
