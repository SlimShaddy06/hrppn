<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Employee;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Auth\Access\HandlesAuthorization;

class EmployeePolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:Employee');
    }

    public function view(User $user, Employee $employee): bool
    {
        if (! $user->can('View:Employee')) {
            return false;
        }

        return $this->accessibleInActiveBranch($user, $employee);
    }

    public function create(User $user): bool
    {
        return $user->can('Create:Employee');
    }

    public function update(User $user, Employee $employee): bool
    {
        if (! $user->can('Update:Employee')) {
            return false;
        }

        return $this->accessibleInActiveBranch($user, $employee);
    }

    public function delete(User $user, Employee $employee): bool
    {
        if (! $user->can('Delete:Employee')) {
            return false;
        }

        return $this->accessibleInActiveBranch($user, $employee);
    }

    protected function accessibleInActiveBranch(User $user, Employee $employee): bool
    {
        $branchId = app(BranchContext::class)->id();

        if ($branchId !== null) {
            return $employee->employments()
                ->withoutGlobalScope('branch')
                ->where('branch_id', $branchId)
                ->exists();
        }

        return $user->isStateWideUser();
    }
}
