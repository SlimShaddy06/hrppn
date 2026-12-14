<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\EmployeeDeduction;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Auth\Access\HandlesAuthorization;

class EmployeeDeductionPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:EmployeeDeduction');
    }

    public function view(User $user, EmployeeDeduction $deduction): bool
    {
        return $user->can('View:EmployeeDeduction') && $this->sameBranch($user, $deduction->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->can('Create:EmployeeDeduction');
    }

    public function update(User $user, EmployeeDeduction $deduction): bool
    {
        return $user->can('Update:EmployeeDeduction') && $this->sameBranch($user, $deduction->branch_id);
    }

    public function delete(User $user, EmployeeDeduction $deduction): bool
    {
        return $user->can('Delete:EmployeeDeduction') && $this->sameBranch($user, $deduction->branch_id);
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
