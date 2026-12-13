<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\BranchTransfer;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Auth\Access\HandlesAuthorization;

class BranchTransferPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:BranchTransfer');
    }

    public function view(User $user, BranchTransfer $transfer): bool
    {
        if (! $user->can('View:BranchTransfer')) {
            return false;
        }

        if ($user->isStateWideUser()) {
            return true;
        }

        $branchId = app(BranchContext::class)->id();

        return $branchId !== null
            && ($transfer->from_branch_id === $branchId || $transfer->to_branch_id === $branchId);
    }

    public function create(User $user): bool
    {
        return $user->can('Create:BranchTransfer');
    }

    public function approve(User $user, BranchTransfer $transfer): bool
    {
        return $user->isStateWideUser() && $user->can('Approve:BranchTransfer');
    }

    public function delete(User $user, BranchTransfer $transfer): bool
    {
        if (! $user->can('Delete:BranchTransfer')) {
            return false;
        }

        if ($user->isStateWideUser()) {
            return true;
        }

        $branchId = app(BranchContext::class)->id();

        return $branchId !== null && $transfer->from_branch_id === $branchId;
    }
}
