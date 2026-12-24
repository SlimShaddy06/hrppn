<?php

declare(strict_types=1);

namespace App\Filament\Resources\Employments\Pages;

use App\Filament\Resources\Employments\Actions\ManageStaffLoginAction;
use App\Filament\Resources\Employments\Concerns\InteractsWithStaffProfile;
use App\Filament\Resources\Employments\EmploymentResource;
use App\Models\Employment;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class ViewEmployment extends ViewRecord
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
                ->visible(fn (): bool => $this->record instanceof Employment && ! $this->record->is_archived)
                ->url(fn (): string => EmploymentResource::getUrl('edit', [
                    'record' => $this->record,
                    'section' => $this->activeSection,
                ])),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return $this->fillStaffProfileFormData($data, maskSensitive: true);
    }
}
