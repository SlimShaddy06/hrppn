<?php

declare(strict_types=1);

namespace App\Actions\Employee;

use App\Enums\SalaryChangeReason;
use App\Enums\ServiceEventType;
use App\Models\Employment;
use App\Models\SalaryHistory;
use App\Support\MoneyHelper;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use LogicException;

class UpdateBasicSalaryAction
{
    public function __construct(
        protected RecordServiceEventAction $recordServiceEvent,
    ) {}

    public function execute(
        Employment $employment,
        int $newAmountSen,
        CarbonInterface $effectiveDate,
        SalaryChangeReason $reason,
        ?string $notes = null,
    ): SalaryHistory {
        if ($employment->is_archived) {
            throw new LogicException(__('hrppn.errors.archived_employment_readonly'));
        }

        if ($newAmountSen < 0) {
            throw new LogicException(__('hrppn.errors.invalid_salary_amount'));
        }

        return DB::transaction(function () use ($employment, $newAmountSen, $effectiveDate, $reason, $notes): SalaryHistory {
            $oldAmountSen = $employment->current_basic_salary_sen;

            $employment->update([
                'current_basic_salary_sen' => $newAmountSen,
            ]);

            /** @var SalaryHistory $history */
            $history = SalaryHistory::query()
                ->withoutGlobalScope('branch')
                ->create([
                    'branch_id' => $employment->branch_id,
                    'employment_id' => $employment->getKey(),
                    'old_amount_sen' => $oldAmountSen,
                    'new_amount_sen' => $newAmountSen,
                    'effective_date' => $effectiveDate->toDateString(),
                    'reason' => $reason,
                    'notes' => $notes,
                ]);

            $eventType = match ($reason) {
                SalaryChangeReason::Appointment => ServiceEventType::Appointment,
                SalaryChangeReason::AnnualIncrement => ServiceEventType::AnnualIncrement,
                SalaryChangeReason::Promotion => ServiceEventType::Promotion,
                default => null,
            };

            if ($eventType !== null) {
                $this->recordServiceEvent->execute(
                    employment: $employment,
                    eventType: $eventType,
                    eventDate: $effectiveDate,
                    title: $reason->getLabel().': '.MoneyHelper::formatCents($newAmountSen),
                    description: $notes,
                    effectiveDate: $effectiveDate,
                    payload: [
                        'old_amount_sen' => $oldAmountSen,
                        'new_amount_sen' => $newAmountSen,
                    ],
                );
            }

            return $history;
        });
    }
}
