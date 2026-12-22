<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\SystemRole;
use App\Models\AttendanceLog;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Auth\Access\HandlesAuthorization;

class AttendanceLogPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:AttendanceLog');
    }

    public function view(User $user, AttendanceLog $log): bool
    {
        if (! $user->can('View:AttendanceLog')) {
            return false;
        }

        $log->loadMissing('employee');
        if ($log->employee->user_id === $user->getKey()) {
            return true;
        }

        if ($user->isSuperAdmin() || $user->hasRole([SystemRole::HrPpn->value, SystemRole::BranchAdmin->value])) {
            return $this->sameBranch($user, $log->branch_id);
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->can('Create:AttendanceLog');
    }

    public function delete(User $user, AttendanceLog $log): bool
    {
        if (! ($user->isSuperAdmin() || $user->hasRole([SystemRole::HrPpn->value, SystemRole::BranchAdmin->value]))) {
            return false;
        }

        return $this->sameBranch($user, $log->branch_id);
    }

    public function deleteAny(User $user): bool
    {
        return $user->isSuperAdmin()
            || $user->hasRole([SystemRole::HrPpn->value, SystemRole::BranchAdmin->value]);
    }

    protected function sameBranch(User $user, int $branchId): bool
    {
        $active = app(BranchContext::class)->id();

        return $active !== null
            ? $active === $branchId
            : ($user->isSuperAdmin() || $user->branches()->whereKey($branchId)->exists());
    }
}
