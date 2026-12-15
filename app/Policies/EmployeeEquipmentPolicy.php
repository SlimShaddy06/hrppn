<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\BranchType;
use App\Models\EmployeeEquipment;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Auth\Access\HandlesAuthorization;

class EmployeeEquipmentPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:EmployeeEquipment');
    }

    public function view(User $user, EmployeeEquipment $equipment): bool
    {
        return $user->can('View:EmployeeEquipment') && $this->sameBranch($user, $equipment->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->can('Create:EmployeeEquipment');
    }

    public function update(User $user, EmployeeEquipment $equipment): bool
    {
        return $user->can('Update:EmployeeEquipment') && $this->sameBranch($user, $equipment->branch_id);
    }

    public function delete(User $user, EmployeeEquipment $equipment): bool
    {
        return $user->can('Delete:EmployeeEquipment') && $this->sameBranch($user, $equipment->branch_id);
    }

    protected function sameBranch(User $user, int $branchId): bool
    {
        $active = app(BranchContext::class)->id();

        if ($active !== null) {
            if ($active === $branchId) {
                return true;
            }

            return $user->isStateWideUser()
                && app(BranchContext::class)->branch()?->type === BranchType::PPN;
        }

        return $user->isStateWideUser() || $user->branches()->whereKey($branchId)->exists();
    }
}
