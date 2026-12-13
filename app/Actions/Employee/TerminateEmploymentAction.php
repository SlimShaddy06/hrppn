<?php

declare(strict_types=1);

namespace App\Actions\Employee;

use App\Enums\EmploymentStatus;
use App\Enums\ServiceEventType;
use App\Enums\TerminationReason;
use App\Models\Employment;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use LogicException;

class TerminateEmploymentAction
{
    public function __construct(
        protected RecordServiceEventAction $recordServiceEvent,
    ) {}

    /**
     * @param  array<string, bool>  $offboardingChecklist
     */
    public function execute(
        Employment $employment,
        CarbonInterface $terminatedAt,
        TerminationReason $reason,
        ?string $notes = null,
        array $offboardingChecklist = [],
    ): Employment {
        if ($employment->is_archived) {
            throw new LogicException(__('hrppn.errors.archived_employment_readonly'));
        }

        return DB::transaction(function () use ($employment, $terminatedAt, $reason, $notes, $offboardingChecklist): Employment {
            $employment->update([
                'status' => EmploymentStatus::Terminated,
                'terminated_at' => $terminatedAt->toDateString(),
                'termination_reason' => $reason,
                'termination_notes' => $notes,
                'offboarding_checklist' => $offboardingChecklist,
            ]);

            $this->recordServiceEvent->execute(
                employment: $employment,
                eventType: ServiceEventType::Termination,
                eventDate: $terminatedAt,
                title: $reason->getLabel(),
                description: $notes,
                effectiveDate: $terminatedAt,
                payload: [
                    'reason' => $reason->value,
                    'offboarding_checklist' => $offboardingChecklist,
                ],
            );

            return $employment->fresh() ?? $employment;
        });
    }
}
