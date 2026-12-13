<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Position;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Auth\Access\HandlesAuthorization;

class PositionPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:Position');
    }

    public function view(User $user, Position $position): bool
    {
        return $user->can('View:Position') && $this->sameBranch($user, $position->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->can('Create:Position');
    }

    public function update(User $user, Position $position): bool
    {
        return $user->can('Update:Position') && $this->sameBranch($user, $position->branch_id);
    }

    public function delete(User $user, Position $position): bool
    {
        return $user->can('Delete:Position') && $this->sameBranch($user, $position->branch_id);
    }

    protected function sameBranch(User $user, int $branchId): bool
    {
        $active = app(BranchContext::class)->id();

        if ($active !== null) {
            return $active === $branchId;
        }

        return $user->isStateWideUser() || $user->branches()->whereKey($branchId)->exists();
    }
}
