<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\SystemRole;
use App\Models\PublicHoliday;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Auth\Access\HandlesAuthorization;

class PublicHolidayPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:PublicHoliday');
    }

    public function view(User $user, PublicHoliday $holiday): bool
    {
        if (! $user->can('View:PublicHoliday')) {
            return false;
        }

        if ($holiday->branch_id === null || $user->isSuperAdmin()) {
            return true;
        }

        return $this->sameBranch($user, $holiday->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->can('Create:PublicHoliday');
    }

    public function update(User $user, PublicHoliday $holiday): bool
    {
        if (! $user->can('Update:PublicHoliday')) {
            return false;
        }

        if ($holiday->branch_id === null) {
            return $user->isSuperAdmin();
        }

        return $this->sameBranch($user, $holiday->branch_id);
    }

    public function delete(User $user, PublicHoliday $holiday): bool
    {
        if (! $user->can('Delete:PublicHoliday')) {
            return false;
        }

        if ($holiday->branch_id === null) {
            return $user->isSuperAdmin();
        }

        return $this->sameBranch($user, $holiday->branch_id);
    }

    protected function sameBranch(User $user, int $branchId): bool
    {
        $active = app(BranchContext::class)->id();

        if ($active !== null) {
            return $active === $branchId;
        }

        return $user->isSuperAdmin()
            || ($user->hasRole([SystemRole::HrPpn->value, SystemRole::BranchAdmin->value]) && $user->branches()->whereKey($branchId)->exists());
    }
}
