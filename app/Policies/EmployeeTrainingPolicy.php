<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\BranchType;
use App\Enums\SystemRole;
use App\Models\Branch;
use App\Models\EmployeeTraining;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Auth\Access\HandlesAuthorization;
use Spatie\Permission\PermissionRegistrar;

class EmployeeTrainingPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:EmployeeTraining');
    }

    public function view(User $user, EmployeeTraining $training): bool
    {
        if ($training->employee?->user_id === $user->getKey()) {
            return true;
        }

        $activeBranchId = app(BranchContext::class)->id();

        if ($activeBranchId !== null) {
            if ($training->branch_id === $activeBranchId || ($user->isStateWideUser() && app(BranchContext::class)->branch()?->type === BranchType::PPN)) {
                return $user->can('View:EmployeeTraining');
            }

            return false;
        }

        if ($user->isStateWideUser()) {
            if ($user->isSuperAdmin()) {
                return true;
            }

            $ppnId = Branch::query()->where('type', BranchType::PPN)->value('id');
            if ($ppnId !== null) {
                app(PermissionRegistrar::class)->setPermissionsTeamId((int) $ppnId);
                $user->unsetRelation('roles')->unsetRelation('permissions');
            }

            return $user->can('View:EmployeeTraining');
        }

        if (! $user->branches()->whereKey($training->branch_id)->exists()) {
            return false;
        }

        app(PermissionRegistrar::class)->setPermissionsTeamId($training->branch_id);
        $user->unsetRelation('roles')->unsetRelation('permissions');

        return $user->can('View:EmployeeTraining')
            || $user->hasRole(SystemRole::BranchAdmin->value);
    }

    public function create(User $user): bool
    {
        return $user->can('Create:EmployeeTraining');
    }

    public function update(User $user, EmployeeTraining $training): bool
    {
        return $user->can('Update:EmployeeTraining') && $this->sameBranch($user, $training->branch_id);
    }

    public function delete(User $user, EmployeeTraining $training): bool
    {
        return $user->can('Delete:EmployeeTraining') && $this->sameBranch($user, $training->branch_id);
    }

    protected function sameBranch(User $user, int $branchId): bool
    {
        $active = app(BranchContext::class)->id();

        if ($active !== null) {
            if ($active === $branchId) {
                return true;
            }

            return $user->isStateWideUser()
                && app(BranchContext::class)->branch()?->type === BranchType::PPN;
        }

        return $user->isStateWideUser() || $user->branches()->whereKey($branchId)->exists();
    }
}
