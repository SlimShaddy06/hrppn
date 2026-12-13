<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Department;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Auth\Access\HandlesAuthorization;

class DepartmentPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:Department');
    }

    public function view(User $user, Department $department): bool
    {
        return $user->can('View:Department') && $this->sameBranch($user, $department->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->can('Create:Department');
    }

    public function update(User $user, Department $department): bool
    {
        return $user->can('Update:Department') && $this->sameBranch($user, $department->branch_id);
    }

    public function delete(User $user, Department $department): bool
    {
        return $user->can('Delete:Department') && $this->sameBranch($user, $department->branch_id);
    }

    protected function sameBranch(User $user, int $branchId): bool
    {
        $active = app(BranchContext::class)->id();

        if ($active !== null) {
            return $active === $branchId;
        }

        return $user->isStateWideUser() || $user->branches()->whereKey($branchId)->exists();
    }
}
