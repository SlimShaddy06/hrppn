<?php

declare(strict_types=1);

namespace App\Filament\Resources\MyLeaves\Pages;

use App\Enums\HalfDayPeriod;
use App\Filament\Resources\MyLeaves\MyLeaveResource;
use App\Models\LeaveApplication;
use App\Services\Leave\LeaveApplicationService;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use LogicException;

class CreateMyLeave extends CreateRecord
{
    protected static string $resource = MyLeaveResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $employment = MyLeaveResource::resolveActiveEmployment();
        if ($employment === null) {
            Notification::make()
                ->title(__('hrppn.dashboard.no_linked_employee'))
                ->danger()
                ->send();

            $this->halt();

            return new LeaveApplication;
        }

        try {
            $startDate = CarbonImmutable::parse((string) $data['start_date']);
            $leaveTypeId = (int) $data['leave_type_id'];

            if (! MyLeaveResource::getVisibleEntitlements($employment, $startDate->year)->contains('leave_type_id', $leaveTypeId)) {
                throw new LogicException(__('hrppn.errors.leave_type_not_assigned'));
            }

            $halfDayPeriod = isset($data['half_day_period']) && is_string($data['half_day_period'])
                ? HalfDayPeriod::tryFrom($data['half_day_period'])
                : null;

            return app(LeaveApplicationService::class)->submit(
                employment: $employment,
                leaveTypeId: $leaveTypeId,
                startDate: $startDate,
                endDate: CarbonImmutable::parse((string) $data['end_date']),
                reason: (string) $data['reason'],
                isHalfDay: (bool) ($data['is_half_day'] ?? false),
                halfDayPeriod: $halfDayPeriod,
                supportingDocumentPath: isset($data['supporting_document_path']) && is_string($data['supporting_document_path']) ? $data['supporting_document_path'] : null,
            );
        } catch (LogicException $e) {
            Notification::make()
                ->title($e->getMessage())
                ->danger()
                ->send();

            $this->halt();

            return new LeaveApplication;
        }
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return __('hrppn.resources.my_leave.submitted_notice');
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
