<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Activity;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Auth\Access\HandlesAuthorization;

class ActivityPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:Activity');
    }

    public function view(User $user, Activity $activity): bool
    {
        if (! $user->can('View:Activity')) {
            return false;
        }

        if ($activity->branch_id === null) {
            return $user->isStateWideUser();
        }

        $activeBranchId = app(BranchContext::class)->id();

        if ($activeBranchId !== null) {
            return $activity->branch_id === $activeBranchId;
        }

        return $user->branches()->whereKey($activity->branch_id)->exists();
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Activity $activity): bool
    {
        return false;
    }

    public function delete(User $user, Activity $activity): bool
    {
        return false;
    }
}
