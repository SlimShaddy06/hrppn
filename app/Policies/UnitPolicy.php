<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Unit;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Auth\Access\HandlesAuthorization;

class UnitPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:Unit');
    }

    public function view(User $user, Unit $unit): bool
    {
        return $user->can('View:Unit') && $this->sameBranch($user, $unit->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->can('Create:Unit');
    }

    public function update(User $user, Unit $unit): bool
    {
        return $user->can('Update:Unit') && $this->sameBranch($user, $unit->branch_id);
    }

    public function delete(User $user, Unit $unit): bool
    {
        return $user->can('Delete:Unit') && $this->sameBranch($user, $unit->branch_id);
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
