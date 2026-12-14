<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\DeductionType;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Auth\Access\HandlesAuthorization;

class DeductionTypePolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:DeductionType');
    }

    public function view(User $user, DeductionType $deductionType): bool
    {
        return $user->can('View:DeductionType') && $this->sameBranch($user, $deductionType->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->can('Create:DeductionType');
    }

    public function update(User $user, DeductionType $deductionType): bool
    {
        return $user->can('Update:DeductionType') && $this->sameBranch($user, $deductionType->branch_id);
    }

    public function delete(User $user, DeductionType $deductionType): bool
    {
        return $user->can('Delete:DeductionType') && $this->sameBranch($user, $deductionType->branch_id);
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
