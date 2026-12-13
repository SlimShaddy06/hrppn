<?php

declare(strict_types=1);

namespace App\Actions\Employee;

use App\Enums\ServiceEventType;
use App\Models\Employment;
use App\Models\ServiceEvent;
use Carbon\CarbonInterface;

class RecordServiceEventAction
{
    /**
     * @param  array<string, mixed>|null  $payload
     */
    public function execute(
        Employment $employment,
        ServiceEventType $eventType,
        CarbonInterface $eventDate,
        string $title,
        ?string $description = null,
        ?CarbonInterface $effectiveDate = null,
        ?array $payload = null,
    ): ServiceEvent {
        return ServiceEvent::query()
            ->withoutGlobalScope('branch')
            ->create([
                'branch_id' => $employment->branch_id,
                'employment_id' => $employment->getKey(),
                'employee_id' => $employment->employee_id,
                'event_type' => $eventType,
                'event_date' => $eventDate->toDateString(),
                'effective_date' => ($effectiveDate ?? $eventDate)->toDateString(),
                'title' => $title,
                'description' => $description,
                'payload' => $payload,
            ]);
    }
}
