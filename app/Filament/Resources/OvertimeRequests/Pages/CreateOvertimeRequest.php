<?php

declare(strict_types=1);

namespace App\Filament\Resources\OvertimeRequests\Pages;

use App\Enums\OvertimeDayType;
use App\Enums\OvertimeStatus;
use App\Filament\Resources\OvertimeRequests\OvertimeRequestResource;
use App\Models\Employment;
use App\Models\OvertimeRequest;
use App\Services\Payroll\OvertimeCalculator;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateOvertimeRequest extends CreateRecord
{
    protected static string $resource = OvertimeRequestResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        /** @var Employment $employment */
        $employment = Employment::query()->findOrFail((int) $data['employment_id']);
        $dayType = OvertimeDayType::from((string) $data['day_type']);
        $hours = (float) $data['hours'];

        $computed = app(OvertimeCalculator::class)->calculate($employment, $dayType, $hours);

        return OvertimeRequest::query()->create([
            'branch_id' => $employment->branch_id,
            'employment_id' => $employment->getKey(),
            'employee_id' => $employment->employee_id,
            'work_date' => $data['work_date'],
            'day_type' => $dayType,
            'hours' => $hours,
            'hourly_rate_sen' => $computed['hourly_rate_sen'],
            'multiplier_bps' => $computed['multiplier_bps'],
            'calculated_amount_sen' => $computed['amount_sen'],
            'reason' => (string) $data['reason'],
            'attachment_path' => isset($data['attachment_path']) && is_string($data['attachment_path']) && $data['attachment_path'] !== ''
                ? $data['attachment_path']
                : null,
            'attachment_disk' => 'private',
            'status' => OvertimeStatus::Pending,
        ]);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
