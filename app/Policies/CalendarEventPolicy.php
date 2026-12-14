<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\SystemRole;
use App\Models\CalendarEvent;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Auth\Access\HandlesAuthorization;

class CalendarEventPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $this->isAdminRole($user);
    }

    public function view(User $user, CalendarEvent $event): bool
    {
        if (! $this->isAdminRole($user)) {
            return false;
        }

        if ($event->branch_id === null || $this->canManageGlobal($user)) {
            return true;
        }

        return $this->sameBranch($user, $event->branch_id);
    }

    public function create(User $user): bool
    {
        return $this->isAdminRole($user);
    }

    public function update(User $user, CalendarEvent $event): bool
    {
        if (! $this->isAdminRole($user)) {
            return false;
        }

        if ($event->branch_id === null) {
            return $this->canManageGlobal($user);
        }

        if ($this->canManageGlobal($user)) {
            return true;
        }

        return $this->sameBranch($user, $event->branch_id);
    }

    public function delete(User $user, CalendarEvent $event): bool
    {
        return $this->update($user, $event);
    }

    private function canManageGlobal(User $user): bool
    {
        return $user->isStateWideUser() || $user->hasAnyBranchRole([SystemRole::HrPpn->value]);
    }

    private function isAdminRole(User $user): bool
    {
        return $user->isStateWideUser() || $user->hasRole([
            SystemRole::HrPpn->value,
            SystemRole::BranchAdmin->value,
        ]);
    }

    private function sameBranch(User $user, int $branchId): bool
    {
        $activeBranchId = app(BranchContext::class)->id();

        return $activeBranchId === $branchId && $user->branches()->whereKey($branchId)->exists();
    }
}
