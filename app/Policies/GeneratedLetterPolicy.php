<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\GeneratedLetter;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Auth\Access\HandlesAuthorization;

class GeneratedLetterPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:GeneratedLetter');
    }

    public function view(User $user, GeneratedLetter $letter): bool
    {
        return $user->can('View:GeneratedLetter') && $this->sameBranch($user, $letter->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->can('Create:GeneratedLetter');
    }

    protected function sameBranch(User $user, int $branchId): bool
    {
        $active = app(BranchContext::class)->id();

        return $active !== null
            ? $active === $branchId
            : ($user->isSuperAdmin() || $user->branches()->whereKey($branchId)->exists());
    }
}
