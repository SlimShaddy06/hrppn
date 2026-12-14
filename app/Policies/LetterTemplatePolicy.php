<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\LetterTemplate;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Auth\Access\HandlesAuthorization;

class LetterTemplatePolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:LetterTemplate');
    }

    public function view(User $user, LetterTemplate $template): bool
    {
        if (! $user->can('View:LetterTemplate')) {
            return false;
        }

        return $template->branch_id === null || $this->sameBranch($user, $template->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->can('Create:LetterTemplate');
    }

    public function update(User $user, LetterTemplate $template): bool
    {
        if (! $user->can('Update:LetterTemplate')) {
            return false;
        }

        if ($template->branch_id === null) {
            return $user->isSuperAdmin() || $user->hasRole('hr_ppn');
        }

        return $this->sameBranch($user, $template->branch_id);
    }

    public function delete(User $user, LetterTemplate $template): bool
    {
        return $this->update($user, $template) && $user->can('Delete:LetterTemplate');
    }

    protected function sameBranch(User $user, int $branchId): bool
    {
        $active = app(BranchContext::class)->id();

        return $active !== null
            ? $active === $branchId
            : ($user->isSuperAdmin() || $user->branches()->whereKey($branchId)->exists());
    }
}
