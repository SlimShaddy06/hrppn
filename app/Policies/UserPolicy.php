<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Auth\Access\HandlesAuthorization;

class UserPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:User');
    }

    public function view(User $user, User $model): bool
    {
        if ($user->is($model)) {
            return true;
        }

        if (! $user->can('View:User')) {
            return false;
        }

        return $this->belongsToActiveBranch($user, $model);
    }

    public function create(User $user): bool
    {
        return $user->can('Create:User');
    }

    public function update(User $user, User $model): bool
    {
        if ($model->isSuperAdmin() && ! $user->isSuperAdmin()) {
            return false;
        }

        if (! $user->can('Update:User')) {
            return false;
        }

        return $this->belongsToActiveBranch($user, $model);
    }

    public function delete(User $user, User $model): bool
    {
        if ($user->is($model) || $model->isSuperAdmin()) {
            return false;
        }

        if (! $user->can('Delete:User')) {
            return false;
        }

        return $this->belongsToActiveBranch($user, $model);
    }

    public function restore(User $user, User $model): bool
    {
        if (! $user->can('Restore:User')) {
            return false;
        }

        return $this->belongsToActiveBranch($user, $model);
    }

    public function forceDelete(User $user, User $model): bool
    {
        return $user->isSuperAdmin() && ! $user->is($model);
    }

    protected function belongsToActiveBranch(User $actor, User $target): bool
    {
        $branchId = app(BranchContext::class)->id();

        if ($branchId === null) {
            return $actor->isStateWideUser();
        }

        return $target->branches()->whereKey($branchId)->exists();
    }
}
