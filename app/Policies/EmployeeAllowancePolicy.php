<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\EmployeeAllowance;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Auth\Access\HandlesAuthorization;

class EmployeeAllowancePolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:EmployeeAllowance');
    }

    public function view(User $user, EmployeeAllowance $allowance): bool
    {
        return $user->can('View:EmployeeAllowance') && $this->sameBranch($user, $allowance->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->can('Create:EmployeeAllowance');
    }

    public function update(User $user, EmployeeAllowance $allowance): bool
    {
        return $user->can('Update:EmployeeAllowance') && $this->sameBranch($user, $allowance->branch_id);
    }

    public function delete(User $user, EmployeeAllowance $allowance): bool
    {
        return $user->can('Delete:EmployeeAllowance') && $this->sameBranch($user, $allowance->branch_id);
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
