<?php

declare(strict_types=1);

namespace App\Filament\Resources\Employments\Pages;

use App\Actions\Employee\RequestBranchTransferAction;
use App\Actions\Employee\TerminateEmploymentAction;
use App\Actions\Employee\UpdateBasicSalaryAction;
use App\Enums\SalaryChangeReason;
use App\Enums\TerminationReason;
use App\Filament\Resources\Employments\Actions\ManageStaffLoginAction;
use App\Filament\Resources\Employments\EmploymentResource;
use App\Models\Branch;
use App\Models\Employment;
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

class EditEmployment extends EditRecord
{
    protected static string $resource = EmploymentResource::class;

    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return true;
    }

    public function getContentTabLabel(): ?string
    {
        return __('hrppn.resources.employment.tabs.personal');
    }

    public function getContentTabIcon(): string
    {
        return 'heroicon-o-user-circle';
    }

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
        ]);

        return implode(' • ', $parts);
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
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Employment $record */
        $record = $this->record;
        $employee = $record->employee;

        $data['current_basic_salary_rm'] = MoneyHelper::toRinggitString($record->current_basic_salary_sen);
        $data['employee_data'] = [
            'photo_path' => $employee->photo_path,
            'full_name' => $employee->full_name,
            'ic_no' => $employee->ic_no,
            'passport_no' => $employee->passport_no,
            'date_of_birth' => $employee->date_of_birth?->toDateString(),
            'gender' => $employee->gender?->value,
            'race' => $employee->race,
            'religion' => $employee->religion,
            'marital_status' => $employee->marital_status?->value,
            'nationality' => $employee->nationality,
            'phone' => $employee->phone,
            'personal_email' => $employee->personal_email,
            'permanent_address' => $employee->permanent_address,
            'correspondence_address' => $employee->correspondence_address,
            'epf_no' => $employee->epf_no,
            'socso_no' => $employee->socso_no,
            'income_tax_no' => $employee->income_tax_no,
            'pcb_category' => $employee->pcb_category?->value,
            'has_zakat' => $employee->has_zakat,
            'zakat_amount_rm' => MoneyHelper::toRinggitString($employee->zakat_amount_sen),
            'epf_employee_rate' => $employee->epf_employee_rate,
            'bank_name' => $employee->bank_name,
            'bank_account_no' => $employee->bank_account_no,
        ];

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Employment $record */
        /** @var array<string, mixed> $employeeData */
        $employeeData = is_array($data['employee_data'] ?? null) ? $data['employee_data'] : [];
        unset($data['employee_data'], $data['current_basic_salary_rm']);

        $zakatRm = $employeeData['zakat_amount_rm'] ?? 0;
        $employeeData['zakat_amount_sen'] = MoneyHelper::toCents(is_string($zakatRm) || is_int($zakatRm) || is_float($zakatRm) ? $zakatRm : 0);
        unset($employeeData['zakat_amount_rm']);

        $record->employee->update($employeeData);
        $record->update($data);

        return $record;
    }
}
