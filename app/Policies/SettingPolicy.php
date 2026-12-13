<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Setting;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Auth\Access\HandlesAuthorization;

class SettingPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:Setting');
    }

    public function view(User $user, Setting $setting): bool
    {
        if (! $user->can('View:Setting')) {
            return false;
        }

        return $this->canAccessSettingBranch($user, $setting);
    }

    public function create(User $user): bool
    {
        return $user->can('Create:Setting');
    }

    public function update(User $user, Setting $setting): bool
    {
        if (! $user->can('Update:Setting')) {
            return false;
        }

        return $this->canAccessSettingBranch($user, $setting);
    }

    public function delete(User $user, Setting $setting): bool
    {
        if (! $user->can('Delete:Setting')) {
            return false;
        }

        return $this->canAccessSettingBranch($user, $setting);
    }

    protected function canAccessSettingBranch(User $user, Setting $setting): bool
    {
        if ($setting->branch_id === null) {
            return $user->isStateWideUser();
        }

        $activeBranchId = app(BranchContext::class)->id();

        if ($activeBranchId !== null) {
            return $setting->branch_id === $activeBranchId;
        }

        return $user->branches()->whereKey($setting->branch_id)->exists();
    }
}
