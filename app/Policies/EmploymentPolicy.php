<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\BranchType;
use App\Models\Employment;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Auth\Access\HandlesAuthorization;

class EmploymentPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:Employment');
    }

    public function view(User $user, Employment $employment): bool
    {
        if (! $user->can('View:Employment')) {
            return false;
        }

        return $this->sameBranch($user, $employment->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->can('Create:Employment');
    }

    public function update(User $user, Employment $employment): bool
    {
        if ($employment->is_archived) {
            return false;
        }

        if (! $user->can('Update:Employment')) {
            return false;
        }

        return $this->sameBranch($user, $employment->branch_id);
    }

    public function delete(User $user, Employment $employment): bool
    {
        if ($employment->is_archived) {
            return false;
        }

        if (! $user->can('Delete:Employment')) {
            return false;
        }

        return $this->sameBranch($user, $employment->branch_id);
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
