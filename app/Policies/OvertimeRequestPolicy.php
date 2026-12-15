<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\OvertimeStatus;
use App\Enums\SystemRole;
use App\Models\OvertimeRequest;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Auth\Access\HandlesAuthorization;

class OvertimeRequestPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:OvertimeRequest');
    }

    public function view(User $user, OvertimeRequest $overtime): bool
    {
        if (! $user->can('View:OvertimeRequest')) {
            return false;
        }

        $overtime->loadMissing('employee');

        if ($overtime->employee->user_id === $user->getKey()) {
            return true;
        }

        if ($user->isSuperAdmin() || $user->hasRole([SystemRole::HrPpn->value, SystemRole::BranchAdmin->value])) {
            return $this->sameBranch($user, $overtime->branch_id);
        }

        $overtime->loadMissing('employment');

        return $this->sameBranch($user, $overtime->branch_id) && $overtime->employment->isSupervisedByUser($user);
    }

    public function create(User $user): bool
    {
        return $user->can('Create:OvertimeRequest');
    }

    public function update(User $user, OvertimeRequest $overtime): bool
    {
        return $overtime->status === OvertimeStatus::Pending
            && $user->can('Update:OvertimeRequest')
            && $this->sameBranch($user, $overtime->branch_id);
    }

    public function approve(User $user, OvertimeRequest $overtime): bool
    {
        if ($overtime->status !== OvertimeStatus::Pending || ! $this->sameBranch($user, $overtime->branch_id)) {
            return false;
        }

        if ($user->can('Approve:OvertimeRequest')) {
            return true;
        }

        $overtime->loadMissing('employment');

        return $overtime->employment->isSupervisedByUser($user);
    }

    public function delete(User $user, OvertimeRequest $overtime): bool
    {
        if ($overtime->payroll_run_id !== null) {
            return false;
        }

        $overtime->loadMissing('employee');

        $isOwnPending = $overtime->employee->user_id === $user->getKey()
            && $overtime->status === OvertimeStatus::Pending;

        if ($isOwnPending && $user->can('Delete:OvertimeRequest')) {
            return true;
        }

        return $overtime->status === OvertimeStatus::Pending
            && $user->can('Delete:OvertimeRequest')
            && $this->sameBranch($user, $overtime->branch_id);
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
