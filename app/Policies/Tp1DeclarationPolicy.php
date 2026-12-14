<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\SystemRole;
use App\Enums\Tp1Status;
use App\Models\Tp1Declaration;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Auth\Access\HandlesAuthorization;

class Tp1DeclarationPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:Tp1Declaration');
    }

    public function view(User $user, Tp1Declaration $declaration): bool
    {
        if (! $user->can('View:Tp1Declaration')) {
            return false;
        }

        if ($declaration->user_id === $user->getKey()) {
            return true;
        }

        if ($user->isSuperAdmin() || $user->hasRole([SystemRole::HrPpn->value, SystemRole::BranchAdmin->value])) {
            return $this->sameBranch($user, $declaration->branch_id);
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->can('Create:Tp1Declaration');
    }

    public function approve(User $user, Tp1Declaration $declaration): bool
    {
        return $declaration->status === Tp1Status::Pending
            && $user->can('Approve:Tp1Declaration')
            && $this->sameBranch($user, $declaration->branch_id);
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
