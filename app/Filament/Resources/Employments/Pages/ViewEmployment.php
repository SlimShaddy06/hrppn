<?php

declare(strict_types=1);

namespace App\Filament\Resources\Employments\Pages;

use App\Filament\Resources\Employments\Actions\ManageStaffLoginAction;
use App\Filament\Resources\Employments\EmploymentResource;
use App\Models\Employment;
use App\Support\MoneyHelper;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;

class ViewEmployment extends ViewRecord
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

            Action::make('salary_confirmation')
                ->label(__('hrppn.resources.my_payslip.actions.salary_confirmation'))
                ->icon('heroicon-o-document-text')
                ->color('gray')
                ->visible(fn (): bool => $this->record instanceof Employment)
                ->url(fn (): string => route('payroll.employment.salary-confirmation', ['employment' => $this->record]))
                ->openUrlInNewTab(),

            Action::make('borang_ea')
                ->label(__('hrppn.resources.my_payslip.actions.borang_ea'))
                ->icon('heroicon-o-document-check')
                ->color('success')
                ->visible(fn (): bool => $this->record instanceof Employment)
                ->url(fn (): string => route('payroll.employment.borang-ea', [
                    'employment' => $this->record,
                    'year' => (int) now()->year,
                ]))
                ->openUrlInNewTab(),

            EditAction::make()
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
        $canViewSensitive = EmploymentResource::canViewUnmaskedSensitiveData();

        $data['current_basic_salary_rm'] = MoneyHelper::toRinggitString($record->current_basic_salary_sen);
        $data['employee_data'] = [
            'photo_path' => $employee->photo_path,
            'full_name' => $employee->full_name,
            'ic_no' => $canViewSensitive ? $employee->ic_no : $employee->masked_ic,
            'passport_no' => $canViewSensitive ? $employee->passport_no : (filled($employee->passport_no) ? '••••••••' : null),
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
            'income_tax_no' => $canViewSensitive ? $employee->income_tax_no : '••••••••',
            'pcb_category' => $employee->pcb_category?->value,
            'has_zakat' => $employee->has_zakat,
            'zakat_amount_rm' => MoneyHelper::toRinggitString($employee->zakat_amount_sen),
            'epf_employee_rate' => $employee->epf_employee_rate,
            'bank_name' => $employee->bank_name,
            'bank_account_no' => $canViewSensitive ? $employee->bank_account_no : $employee->masked_bank_account,
        ];

        return $data;
    }
}
