<?php

declare(strict_types=1);

namespace App\Actions\Employee;

use App\Enums\EmploymentStatus;
use App\Enums\TransferStatus;
use App\Models\Branch;
use App\Models\BranchTransfer;
use App\Models\Employment;
use App\Models\User;
use Carbon\CarbonInterface;
use LogicException;

class RequestBranchTransferAction
{
    public function execute(
        Employment $fromEmployment,
        Branch $toBranch,
        CarbonInterface $effectiveDate,
        User $requestedBy,
        ?string $reason = null,
        ?int $newDepartmentId = null,
        ?int $newPositionId = null,
    ): BranchTransfer {
        if ($fromEmployment->is_archived || $fromEmployment->status !== EmploymentStatus::Active) {
            throw new LogicException(__('hrppn.errors.transfer_only_active_employment'));
        }

        if ($fromEmployment->branch_id === $toBranch->getKey()) {
            throw new LogicException(__('hrppn.errors.transfer_same_branch'));
        }

        $hasPending = BranchTransfer::query()
            ->withoutGlobalScope('branch')
            ->where('from_employment_id', $fromEmployment->getKey())
            ->where('status', TransferStatus::Pending->value)
            ->exists();

        if ($hasPending) {
            throw new LogicException(__('hrppn.errors.transfer_already_pending'));
        }

        return BranchTransfer::query()
            ->withoutGlobalScope('branch')
            ->create([
                'employee_id' => $fromEmployment->employee_id,
                'from_employment_id' => $fromEmployment->getKey(),
                'from_branch_id' => $fromEmployment->branch_id,
                'to_branch_id' => $toBranch->getKey(),
                'new_department_id' => $newDepartmentId,
                'new_position_id' => $newPositionId,
                'effective_date' => $effectiveDate->toDateString(),
                'reason' => $reason,
                'status' => TransferStatus::Pending,
                'requested_by' => $requestedBy->getKey(),
            ]);
    }
}
