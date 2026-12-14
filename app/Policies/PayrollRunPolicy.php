<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\PayrollRun;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Auth\Access\HandlesAuthorization;

class PayrollRunPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:PayrollRun');
    }

    public function view(User $user, PayrollRun $payrollRun): bool
    {
        return $user->can('View:PayrollRun') && $this->sameBranch($user, $payrollRun->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->can('Create:PayrollRun');
    }

    public function update(User $user, PayrollRun $payrollRun): bool
    {
        return ! $payrollRun->isLocked()
            && $user->can('Update:PayrollRun')
            && $this->sameBranch($user, $payrollRun->branch_id);
    }

    public function delete(User $user, PayrollRun $payrollRun): bool
    {
        return ! $payrollRun->isLocked()
            && $user->can('Delete:PayrollRun')
            && $this->sameBranch($user, $payrollRun->branch_id);
    }

    public function compute(User $user, PayrollRun $payrollRun): bool
    {
        return ! $payrollRun->isLocked()
            && $user->can('Compute:PayrollRun')
            && $this->sameBranch($user, $payrollRun->branch_id);
    }

    public function approve(User $user, PayrollRun $payrollRun): bool
    {
        return ! $payrollRun->isLocked()
            && $user->can('Approve:PayrollRun')
            && $this->sameBranch($user, $payrollRun->branch_id);
    }

    public function lock(User $user, PayrollRun $payrollRun): bool
    {
        return ! $payrollRun->isLocked()
            && $user->can('Lock:PayrollRun')
            && $this->sameBranch($user, $payrollRun->branch_id);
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
