<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\ProfileUpdateStatus;
use App\Enums\SystemRole;
use App\Models\ProfileUpdateRequest;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Auth\Access\HandlesAuthorization;

class ProfileUpdateRequestPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:ProfileUpdateRequest');
    }

    public function view(User $user, ProfileUpdateRequest $request): bool
    {
        if (! $user->can('View:ProfileUpdateRequest')) {
            return false;
        }

        if ($request->user_id === $user->getKey()) {
            return true;
        }

        if ($user->isSuperAdmin() || $user->hasRole([SystemRole::HrPpn->value, SystemRole::BranchAdmin->value])) {
            return $this->sameBranch($user, $request->branch_id);
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->can('Create:ProfileUpdateRequest');
    }

    public function approve(User $user, ProfileUpdateRequest $request): bool
    {
        return $request->status === ProfileUpdateStatus::Pending
            && $user->can('Approve:ProfileUpdateRequest')
            && $this->sameBranch($user, $request->branch_id);
    }

    public function delete(User $user, ProfileUpdateRequest $request): bool
    {
        if ($request->status !== ProfileUpdateStatus::Pending) {
            return false;
        }

        if ($request->user_id === $user->getKey() && $user->can('Delete:ProfileUpdateRequest')) {
            return true;
        }

        return $user->can('Approve:ProfileUpdateRequest') && $this->sameBranch($user, $request->branch_id);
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
