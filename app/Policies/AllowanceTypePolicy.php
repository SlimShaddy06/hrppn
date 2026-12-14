<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\AllowanceType;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Auth\Access\HandlesAuthorization;

class AllowanceTypePolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:AllowanceType');
    }

    public function view(User $user, AllowanceType $allowanceType): bool
    {
        return $user->can('View:AllowanceType') && $this->sameBranch($user, $allowanceType->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->can('Create:AllowanceType');
    }

    public function update(User $user, AllowanceType $allowanceType): bool
    {
        return $user->can('Update:AllowanceType') && $this->sameBranch($user, $allowanceType->branch_id);
    }

    public function delete(User $user, AllowanceType $allowanceType): bool
    {
        return $user->can('Delete:AllowanceType') && $this->sameBranch($user, $allowanceType->branch_id);
    }

    protected function sameBranch(User $user, int $branchId): bool
    {
        $active = app(BranchContext::class)->id();

        if ($active !== null) {
            return $active === $branchId;
        }

        return $user->isSuperAdmin() || $user->branches()->whereKey($branchId)->exists();
    }
}
