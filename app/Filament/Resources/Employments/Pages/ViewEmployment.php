<?php

declare(strict_types=1);

namespace App\Filament\Resources\Employments\Pages;

use App\Filament\Resources\Employments\EmploymentResource;
use App\Models\Employment;
use App\Support\MoneyHelper;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewEmployment extends ViewRecord
{
    protected static string $resource = EmploymentResource::class;

    protected function getHeaderActions(): array
    {
        return [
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
            'full_name' => $employee->full_name,
            'ic_no' => $canViewSensitive ? $employee->ic_no : $employee->masked_ic,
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
