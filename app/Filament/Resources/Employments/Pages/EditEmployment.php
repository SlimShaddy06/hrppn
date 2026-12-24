<?php

declare(strict_types=1);

namespace App\Filament\Resources\Employments\Pages;

use App\Actions\Employee\RequestBranchTransferAction;
use App\Actions\Employee\TerminateEmploymentAction;
use App\Actions\Employee\UpdateBasicSalaryAction;
use App\Enums\SalaryChangeReason;
use App\Enums\TerminationReason;
use App\Enums\WorkScheduleType;
use App\Filament\Resources\Employments\Actions\ManageStaffLoginAction;
use App\Filament\Resources\Employments\Concerns\InteractsWithStaffProfile;
use App\Filament\Resources\Employments\EmploymentResource;
use App\Models\Branch;
use App\Models\Employment;
use App\Models\EmploymentPolicySetting;
use App\Models\User;
use App\Support\MoneyHelper;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class EditEmployment extends EditRecord
{
    use InteractsWithStaffProfile;

    protected static string $resource = EmploymentResource::class;

    protected string $view = 'filament.resources.employments.pages.staff-profile';

    public function getTitle(): string|Htmlable
    {
        if ($this->record instanceof Employment) {
            return $this->record->employee->full_name;
        }

        return parent::getTitle();
    }

    public function getSubheading(): string|Htmlable|null
    {
        if (! $this->record instanceof Employment) {
            return null;
        }

        $parts = array_filter([
            $this->record->staff_no,
            $this->record->branch?->code,
            $this->record->position?->localized_name,
            $this->record->status->getLabel(),
            $this->resolveStaffAccountStatus($this->record)['badge_label'],
        ]);

        return implode(' • ', $parts);
    }

    public function canManageStaffLogin(): bool
    {
        /** @var User|null $actor */
        $actor = Auth::user();

        return $this->record instanceof Employment
            && ! $this->record->is_archived
            && $actor !== null
            && Gate::allows('update', $this->record)
            && ($actor->can('Create:User') || $actor->can('Update:User'));
    }

    protected function onValidationError(ValidationException $exception): void
    {
        $firstField = array_key_first($exception->errors());
        if (is_string($firstField)) {
            $this->activeSection = $this->resolveSectionForField($firstField);
        }

        parent::onValidationError($exception);
    }

    protected function getHeaderActions(): array
    {
        return [
            ManageStaffLoginAction::make(fn (): ?Employment => $this->record instanceof Employment ? $this->record : null),

            Action::make('updateSalary')
                ->label(__('hrppn.resources.employment.actions.update_salary'))
                ->icon('heroicon-o-banknotes')
                ->color('success')
                ->visible(fn (): bool => $this->record instanceof Employment && ! $this->record->is_archived)
                ->form([
                    TextInput::make('new_salary_rm')
                        ->label(__('hrppn.resources.employment.fields.current_basic_salary_rm'))
                        ->numeric()
                        ->prefix('RM')
                        ->required(),
                    DatePicker::make('effective_date')
                        ->label(__('hrppn.common.effective_date'))
                        ->default(now())
                        ->required(),
                    Select::make('reason')
                        ->label(__('hrppn.common.reason'))
                        ->options(SalaryChangeReason::options())
                        ->default(SalaryChangeReason::Adjustment->value)
                        ->required(),
                    Textarea::make('notes')
                        ->label(__('hrppn.common.notes'))
                        ->rows(2),
                ])
                ->action(function (array $data): void {
                    /** @var Employment $record */
                    $record = $this->record;
                    $rawAmount = $data['new_salary_rm'] ?? 0;

                    app(UpdateBasicSalaryAction::class)->execute(
                        employment: $record,
                        newAmountSen: MoneyHelper::toCents(is_string($rawAmount) || is_int($rawAmount) || is_float($rawAmount) ? $rawAmount : 0),
                        effectiveDate: Carbon::parse((string) $data['effective_date']),
                        reason: SalaryChangeReason::from((string) $data['reason']),
                        notes: is_string($data['notes'] ?? null) ? $data['notes'] : null,
                    );

                    $this->refreshFormData(['current_basic_salary_rm']);
                }),

            Action::make('requestTransfer')
                ->label(__('hrppn.resources.employment.actions.request_transfer'))
                ->icon('heroicon-o-arrows-right-left')
                ->color('warning')
                ->visible(false)
                ->form([
                    Select::make('to_branch_id')
                        ->label(__('hrppn.resources.branch_transfer.fields.to_branch'))
                        ->options(function (): array {
                            /** @var Employment $record */
                            $record = $this->record;

                            return Branch::query()
                                ->where('is_active', true)
                                ->whereKeyNot($record->branch_id)
                                ->pluck('name', 'id')
                                ->all();
                        })
                        ->required(),
                    DatePicker::make('effective_date')
                        ->label(__('hrppn.common.effective_date'))
                        ->default(now())
                        ->required(),
                    Textarea::make('reason')
                        ->label(__('hrppn.common.reason'))
                        ->rows(2),
                ])
                ->action(function (array $data): void {
                    /** @var Employment $record */
                    $record = $this->record;
                    /** @var User $actor */
                    $actor = Auth::user();
                    /** @var Branch $toBranch */
                    $toBranch = Branch::query()->findOrFail((int) $data['to_branch_id']);

                    app(RequestBranchTransferAction::class)->execute(
                        fromEmployment: $record,
                        toBranch: $toBranch,
                        effectiveDate: Carbon::parse((string) $data['effective_date']),
                        requestedBy: $actor,
                        reason: is_string($data['reason'] ?? null) ? $data['reason'] : null,
                    );
                }),

            Action::make('terminate')
                ->label(__('hrppn.resources.employment.actions.terminate'))
                ->icon('heroicon-o-user-minus')
                ->color('danger')
                ->visible(fn (): bool => $this->record instanceof Employment && ! $this->record->is_archived)
                ->form([
                    DatePicker::make('terminated_at')
                        ->label(__('hrppn.resources.employment.fields.terminated_at'))
                        ->default(now())
                        ->required(),
                    Select::make('termination_reason')
                        ->label(__('hrppn.resources.employment.fields.termination_reason'))
                        ->options(TerminationReason::options())
                        ->required(),
                    CheckboxList::make('offboarding_items')
                        ->label(__('hrppn.resources.employment.offboarding.checklist_label'))
                        ->options([
                            'assets_returned' => __('hrppn.resources.employment.offboarding.assets_returned'),
                            'access_card_returned' => __('hrppn.resources.employment.offboarding.access_card_returned'),
                            'handover_completed' => __('hrppn.resources.employment.offboarding.handover_completed'),
                            'clearance_signed' => __('hrppn.resources.employment.offboarding.clearance_signed'),
                        ]),
                    Textarea::make('termination_notes')
                        ->label(__('hrppn.resources.employment.fields.termination_notes'))
                        ->rows(2),
                ])
                ->action(function (array $data): void {
                    /** @var Employment $record */
                    $record = $this->record;
                    $checklist = [];
                    foreach ((array) ($data['offboarding_items'] ?? []) as $item) {
                        $checklist[(string) $item] = true;
                    }

                    app(TerminateEmploymentAction::class)->execute(
                        employment: $record,
                        terminatedAt: Carbon::parse((string) $data['terminated_at']),
                        reason: TerminationReason::from((string) $data['termination_reason']),
                        notes: is_string($data['termination_notes'] ?? null) ? $data['termination_notes'] : null,
                        offboardingChecklist: $checklist,
                    );
                }),

            DeleteAction::make()
                ->visible(fn (): bool => $this->record instanceof Employment && ! $this->record->is_archived),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getRedirectUrlParameters(): array
    {
        return [
            'section' => $this->activeSection,
        ];
    }

    protected function getCancelFormAction(): Action
    {
        return Action::make('cancel')
            ->label(__('filament-panels::resources/pages/edit-record.form.actions.cancel.label'))
            ->url(fn (): string => EmploymentResource::getUrl('view', [
                'record' => $this->record,
                'section' => $this->activeSection,
            ]))
            ->color('gray');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return $this->fillStaffProfileFormData($data, maskSensitive: false);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Employment $record */
        /** @var array<string, mixed> $employeeData */
        $employeeData = is_array($data['employee_data'] ?? null) ? $data['employee_data'] : [];
        /** @var array<string, mixed> $policyData */
        $policyData = is_array($data['policy_data'] ?? null) ? $data['policy_data'] : [];
        /** @var array<string, mixed> $appSettingData */
        $appSettingData = is_array($data['app_setting_data'] ?? null) ? $data['app_setting_data'] : [];

        unset(
            $data['employee_data'],
            $data['policy_data'],
            $data['app_setting_data'],
            $data['current_basic_salary_rm'],
        );

        $zakatRm = $employeeData['zakat_amount_rm'] ?? 0;
        $employeeData['zakat_amount_sen'] = MoneyHelper::toCents(is_string($zakatRm) || is_int($zakatRm) || is_float($zakatRm) ? $zakatRm : 0);
        unset($employeeData['zakat_amount_rm']);

        $firstName = trim((string) ($employeeData['first_name'] ?? ''));
        $lastName = trim((string) ($employeeData['last_name'] ?? ''));
        if ($firstName !== '' || $lastName !== '') {
            $employeeData['full_name'] = trim($firstName.' '.$lastName);
        }

        if (($employeeData['family_members_count'] ?? null) === '') {
            $employeeData['family_members_count'] = null;
        }

        $record->employee->update($employeeData);
        $record->update($data);

        if ($policyData !== []) {
            $prorateRaw = $policyData['leave_prorate_override'] ?? null;
            $prorateOverride = ($prorateRaw === null || $prorateRaw === '')
                ? null
                : (bool) (int) $prorateRaw;

            $monthlyLimitRm = $policyData['monthly_claim_limit_rm'] ?? null;
            $annualLimitRm = $policyData['annual_claim_limit_rm'] ?? null;

            $policyAttributes = [
                'branch_id' => $record->branch_id,
                'annual_leave_override_days' => ($policyData['annual_leave_override_days'] ?? null) !== '' && ($policyData['annual_leave_override_days'] ?? null) !== null
                    ? (float) $policyData['annual_leave_override_days']
                    : null,
                'carry_forward_max_days' => ($policyData['carry_forward_max_days'] ?? null) !== '' && ($policyData['carry_forward_max_days'] ?? null) !== null
                    ? (float) $policyData['carry_forward_max_days']
                    : null,
                'leave_prorate_override' => $prorateOverride,
                'leave_notes' => $policyData['leave_notes'] ?? null,
                'claim_eligible' => (bool) ($policyData['claim_eligible'] ?? true),
                'mileage_claim_eligible' => (bool) ($policyData['mileage_claim_eligible'] ?? true),
                'monthly_claim_limit_sen' => ($monthlyLimitRm !== null && $monthlyLimitRm !== '')
                    ? MoneyHelper::toCents(is_string($monthlyLimitRm) || is_int($monthlyLimitRm) || is_float($monthlyLimitRm) ? $monthlyLimitRm : 0)
                    : null,
                'annual_claim_limit_sen' => ($annualLimitRm !== null && $annualLimitRm !== '')
                    ? MoneyHelper::toCents(is_string($annualLimitRm) || is_int($annualLimitRm) || is_float($annualLimitRm) ? $annualLimitRm : 0)
                    : null,
                'claim_notes' => $policyData['claim_notes'] ?? null,
                'work_schedule_type' => $policyData['work_schedule_type'] ?? WorkScheduleType::Standard->value,
                'work_start_time' => $policyData['work_start_time'] ?? '08:00',
                'work_end_time' => $policyData['work_end_time'] ?? '17:00',
                'break_minutes' => (int) ($policyData['break_minutes'] ?? 60),
                'grace_late_minutes' => (int) ($policyData['grace_late_minutes'] ?? 15),
                'overtime_eligible' => (bool) ($policyData['overtime_eligible'] ?? true),
                'timeoff_in_lieu_eligible' => (bool) ($policyData['timeoff_in_lieu_eligible'] ?? false),
                'geofence_required' => (bool) ($policyData['geofence_required'] ?? true),
                'timeoff_notes' => $policyData['timeoff_notes'] ?? null,
                'allow_mobile_checkin' => (bool) ($policyData['allow_mobile_checkin'] ?? true),
                'allow_ess_profile_update' => (bool) ($policyData['allow_ess_profile_update'] ?? true),
                'notify_payslip_email' => (bool) ($policyData['notify_payslip_email'] ?? true),
                'notify_leave_email' => (bool) ($policyData['notify_leave_email'] ?? true),
            ];

            EmploymentPolicySetting::query()
                ->withoutGlobalScope('branch')
                ->updateOrCreate(
                    ['employment_id' => $record->getKey()],
                    $policyAttributes,
                );
        }

        $linkedUser = $record->employee->user;
        /** @var User|null $actor */
        $actor = Auth::user();
        if (
            $linkedUser instanceof User
            && $appSettingData !== []
            && $actor !== null
            && ($actor->can('Update:User') || $actor->isSuperAdmin())
        ) {
            $userUpdates = [];
            if (isset($appSettingData['user_locale']) && in_array($appSettingData['user_locale'], ['ms', 'en'], true)) {
                $userUpdates['locale'] = $appSettingData['user_locale'];
            }
            if (array_key_exists('user_is_active', $appSettingData)) {
                $userUpdates['is_active'] = (bool) $appSettingData['user_is_active'];
            }
            if ($userUpdates !== []) {
                $linkedUser->update($userUpdates);
            }
        }

        return $record;
    }
}
