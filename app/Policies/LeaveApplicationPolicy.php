<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\LeaveStatus;
use App\Enums\SystemRole;
use App\Models\LeaveApplication;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Auth\Access\HandlesAuthorization;

class LeaveApplicationPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:LeaveApplication');
    }

    public function view(User $user, LeaveApplication $application): bool
    {
        if (! $user->can('View:LeaveApplication')) {
            return false;
        }

        $application->loadMissing('employee');

        if ($application->employee->user_id === $user->getKey()) {
            return true;
        }

        if ($user->isSuperAdmin() || $user->hasRole([SystemRole::HrPpn->value, SystemRole::BranchAdmin->value])) {
            return $this->sameBranch($user, $application->branch_id);
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->can('Create:LeaveApplication');
    }

    public function approve(User $user, LeaveApplication $application): bool
    {
        if ($application->status !== LeaveStatus::Pending || ! $this->sameBranch($user, $application->branch_id)) {
            return false;
        }

        if ($user->can('Approve:LeaveApplication')) {
            return true;
        }

        $application->loadMissing('employment');

        return $application->employment->isSupervisedByUser($user);
    }

    public function delete(User $user, LeaveApplication $application): bool
    {
        $application->loadMissing('employee');

        $isOwnPending = $application->employee->user_id === $user->getKey()
            && $application->status === LeaveStatus::Pending;

        if ($isOwnPending && $user->can('Delete:LeaveApplication')) {
            return true;
        }

        return $user->can('Approve:LeaveApplication') && $this->sameBranch($user, $application->branch_id);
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
