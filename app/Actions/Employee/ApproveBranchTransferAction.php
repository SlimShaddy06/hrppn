<?php

declare(strict_types=1);

namespace App\Actions\Employee;

use App\Actions\Organization\GenerateStaffNumberAction;
use App\Enums\EmploymentStatus;
use App\Enums\SalaryChangeReason;
use App\Enums\ServiceEventType;
use App\Enums\TransferStatus;
use App\Models\BranchTransfer;
use App\Models\Employment;
use App\Models\SalaryHistory;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Support\Facades\DB;
use LogicException;

class ApproveBranchTransferAction
{
    public function __construct(
        protected GenerateStaffNumberAction $generateStaffNo,
        protected RecordServiceEventAction $recordServiceEvent,
    ) {}

    public function approve(BranchTransfer $transfer, User $approver, ?string $notes = null): BranchTransfer
    {
        if (! $approver->isStateWideUser()) {
            throw new LogicException(__('hrppn.errors.only_hr_ppn_can_approve_transfer'));
        }

        if ($transfer->status !== TransferStatus::Pending) {
            throw new LogicException(__('hrppn.errors.transfer_not_pending'));
        }

        return app(BranchContext::class)->withoutTenancy(function () use ($transfer, $approver, $notes): BranchTransfer {
            return DB::transaction(function () use ($transfer, $approver, $notes): BranchTransfer {
                $fromEmployment = $transfer->fromEmployment;
                $toBranch = $transfer->toBranch;
                $fromBranch = $transfer->fromBranch;

                // 1. Archive source employment record (read-only historical record)
                $fromEmployment->update([
                    'status' => EmploymentStatus::Transferred,
                    'is_archived' => true,
                ]);

                $this->recordServiceEvent->execute(
                    employment: $fromEmployment,
                    eventType: ServiceEventType::BranchTransfer,
                    eventDate: $transfer->effective_date,
                    title: __('hrppn.events.transferred_out', ['branch' => $toBranch->code]),
                    description: $transfer->reason,
                    effectiveDate: $transfer->effective_date,
                    payload: [
                        'from_branch_id' => $fromBranch->getKey(),
                        'to_branch_id' => $toBranch->getKey(),
                    ],
                );

                // 2. Create new active employment record at destination branch
                $newStaffNo = $this->generateStaffNo->execute($toBranch);

                /** @var Employment $newEmployment */
                $newEmployment = Employment::query()
                    ->withoutGlobalScope('branch')
                    ->create([
                        'employee_id' => $transfer->employee_id,
                        'branch_id' => $toBranch->getKey(),
                        'staff_no' => $newStaffNo,
                        'department_id' => $transfer->new_department_id,
                        'position_id' => $transfer->new_position_id,
                        'grade_id' => $fromEmployment->grade_id,
                        'employment_type_id' => $fromEmployment->employment_type_id,
                        'joined_at' => $transfer->effective_date->toDateString(),
                        'confirmed_at' => $fromEmployment->confirmed_at?->toDateString(),
                        'retirement_date' => $fromEmployment->retirement_date?->toDateString(),
                        'current_basic_salary_sen' => $fromEmployment->current_basic_salary_sen,
                        'status' => EmploymentStatus::Active,
                        'is_archived' => false,
                    ]);

                SalaryHistory::query()
                    ->withoutGlobalScope('branch')
                    ->create([
                        'branch_id' => $toBranch->getKey(),
                        'employment_id' => $newEmployment->getKey(),
                        'old_amount_sen' => $fromEmployment->current_basic_salary_sen,
                        'new_amount_sen' => $fromEmployment->current_basic_salary_sen,
                        'effective_date' => $transfer->effective_date->toDateString(),
                        'reason' => SalaryChangeReason::Adjustment,
                        'notes' => __('hrppn.events.transferred_in', ['branch' => $fromBranch->code]),
                    ]);

                $this->recordServiceEvent->execute(
                    employment: $newEmployment,
                    eventType: ServiceEventType::BranchTransfer,
                    eventDate: $transfer->effective_date,
                    title: __('hrppn.events.transferred_in', ['branch' => $fromBranch->code]),
                    description: $transfer->reason,
                    effectiveDate: $transfer->effective_date,
                    payload: [
                        'from_branch_id' => $fromBranch->getKey(),
                        'from_employment_id' => $fromEmployment->getKey(),
                    ],
                );

                $transfer->update([
                    'to_employment_id' => $newEmployment->getKey(),
                    'status' => TransferStatus::Approved,
                    'approved_by' => $approver->getKey(),
                    'approved_at' => now(),
                    'decision_notes' => $notes,
                ]);

                return $transfer->fresh() ?? $transfer;
            });
        });
    }

    public function reject(BranchTransfer $transfer, User $approver, ?string $notes = null): BranchTransfer
    {
        if (! $approver->isStateWideUser()) {
            throw new LogicException(__('hrppn.errors.only_hr_ppn_can_approve_transfer'));
        }

        if ($transfer->status !== TransferStatus::Pending) {
            throw new LogicException(__('hrppn.errors.transfer_not_pending'));
        }

        $transfer->update([
            'status' => TransferStatus::Rejected,
            'approved_by' => $approver->getKey(),
            'approved_at' => now(),
            'decision_notes' => $notes,
        ]);

        return $transfer->fresh() ?? $transfer;
    }
}
