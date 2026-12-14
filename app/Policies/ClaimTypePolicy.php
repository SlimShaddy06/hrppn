<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ClaimType;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Auth\Access\HandlesAuthorization;

class ClaimTypePolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:ClaimType');
    }

    public function view(User $user, ClaimType $type): bool
    {
        return $user->can('View:ClaimType') && $this->sameBranch($user, $type->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->can('Create:ClaimType');
    }

    public function update(User $user, ClaimType $type): bool
    {
        return $user->can('Update:ClaimType') && $this->sameBranch($user, $type->branch_id);
    }

    public function delete(User $user, ClaimType $type): bool
    {
        return $user->can('Delete:ClaimType') && $this->sameBranch($user, $type->branch_id);
    }

    protected function sameBranch(User $user, int $branchId): bool
    {
        $active = app(BranchContext::class)->id();

        return $active !== null
            ? $active === $branchId
            : ($user->isSuperAdmin() || $user->branches()->whereKey($branchId)->exists());
    }
}
