<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class BranchPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:Branch');
    }

    public function view(User $user, Branch $branch): bool
    {
        if (! $user->can('View:Branch')) {
            return false;
        }

        return $user->canAccessTenant($branch);
    }

    public function create(User $user): bool
    {
        return $user->can('Create:Branch');
    }

    public function update(User $user, Branch $branch): bool
    {
        if (! $user->can('Update:Branch')) {
            return false;
        }

        return $user->isStateWideUser() || $user->canAccessTenant($branch);
    }

    public function delete(User $user, Branch $branch): bool
    {
        return $user->can('Delete:Branch') && $user->isStateWideUser();
    }

    public function restore(User $user, Branch $branch): bool
    {
        return $user->can('Restore:Branch') && $user->isStateWideUser();
    }

    public function forceDelete(User $user, Branch $branch): bool
    {
        return $user->can('ForceDelete:Branch') && $user->isSuperAdmin();
    }
}
