<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\BranchType;
use App\Enums\SystemRole;
use App\Models\Branch;
use App\Models\EmployeeDisciplinaryRecord;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Auth\Access\HandlesAuthorization;
use Spatie\Permission\PermissionRegistrar;

class EmployeeDisciplinaryRecordPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:EmployeeDisciplinaryRecord');
    }

    public function view(User $user, EmployeeDisciplinaryRecord $record): bool
    {
        $activeBranchId = app(BranchContext::class)->id();

        if ($activeBranchId !== null) {
            if ($record->branch_id === $activeBranchId || ($user->isStateWideUser() && app(BranchContext::class)->branch()?->type === BranchType::PPN)) {
                return $user->can('View:EmployeeDisciplinaryRecord');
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

            return $user->can('View:EmployeeDisciplinaryRecord');
        }

        if (! $user->branches()->whereKey($record->branch_id)->exists()) {
            return false;
        }

        app(PermissionRegistrar::class)->setPermissionsTeamId($record->branch_id);
        $user->unsetRelation('roles')->unsetRelation('permissions');

        return $user->can('View:EmployeeDisciplinaryRecord')
            || $user->hasRole(SystemRole::BranchAdmin->value);
    }

    public function create(User $user): bool
    {
        return $user->can('Create:EmployeeDisciplinaryRecord');
    }

    public function update(User $user, EmployeeDisciplinaryRecord $record): bool
    {
        return $user->can('Update:EmployeeDisciplinaryRecord') && $this->sameBranch($user, $record->branch_id);
    }

    public function delete(User $user, EmployeeDisciplinaryRecord $record): bool
    {
        return $user->can('Delete:EmployeeDisciplinaryRecord') && $this->sameBranch($user, $record->branch_id);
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
