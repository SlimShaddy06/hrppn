<?php

declare(strict_types=1);

namespace App\Filament\Resources\LeaveEntitlements\Pages;

use App\Enums\EmploymentStatus;
use App\Filament\Resources\LeaveEntitlements\LeaveEntitlementResource;
use App\Models\Branch;
use App\Models\Employment;
use App\Models\LeaveEntitlement;
use App\Models\LeaveType;
use App\Services\Leave\LeaveEntitlementService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Builder;

class ListLeaveEntitlements extends ListRecords
{
    protected static string $resource = LeaveEntitlementResource::class;

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $yearValue = $this->tableFilters['year']['value'] ?? null;
        $year = is_numeric($yearValue) ? (int) $yearValue : (int) now()->year;

        $counts = LeaveEntitlement::query()
            ->join('leave_types', 'leave_types.id', '=', 'leave_entitlements.leave_type_id')
            ->where('leave_entitlements.year', $year)
            ->selectRaw('leave_types.code as code, count(*) as aggregate')
            ->groupBy('leave_types.code')
            ->pluck('aggregate', 'code');

        $annualCount = (int) ($counts['AL'] ?? 0);
        $medicalCount = (int) ($counts['MC'] ?? 0);
        $otherCount = (int) $counts->except(['AL', 'MC', 'UL'])->sum();
        $allCount = (int) $counts->sum();

        return [
            'annual' => Tab::make(__('hrppn.resources.leave_entitlement.tabs.annual'))
                ->badge($annualCount)
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereHas('leaveType', fn (Builder $q): Builder => $q->where('code', 'AL'))),

            'medical' => Tab::make(__('hrppn.resources.leave_entitlement.tabs.medical'))
                ->badge($medicalCount)
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereHas('leaveType', fn (Builder $q): Builder => $q->where('code', 'MC'))),

            'other' => Tab::make(__('hrppn.resources.leave_entitlement.tabs.other'))
                ->badge($otherCount)
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereHas('leaveType', fn (Builder $q): Builder => $q->whereNotIn('code', ['AL', 'MC', 'UL']))),

            'all' => Tab::make(__('hrppn.resources.leave_entitlement.tabs.all'))
                ->badge($allCount),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('create_manual')
                ->label(__('hrppn.resources.leave_entitlement.actions.create_manual'))
                ->icon('heroicon-o-plus-circle')
                ->color('primary')
                ->schema([
                    Select::make('employment_id')
                        ->label(__('hrppn.resources.leave_entitlement.fields.employee'))
                        ->options(fn (): array => Employment::query()
                            ->with('employee')
                            ->where('is_archived', false)
                            ->where('status', EmploymentStatus::Active->value)
                            ->orderBy('staff_no')
                            ->get()
                            ->mapWithKeys(fn (Employment $emp): array => [$emp->getKey() => "{$emp->staff_no} — {$emp->employee->full_name}"])
                            ->all())
                        ->searchable()
                        ->required(),

                    Select::make('leave_type_id')
                        ->label(__('hrppn.resources.leave_entitlement.fields.leave_type'))
                        ->options(fn (): array => LeaveType::query()
                            ->where('is_active', true)
                            ->orderBy('id')
                            ->get()
                            ->mapWithKeys(fn (LeaveType $type): array => [$type->getKey() => $type->localized_name])
                            ->all())
                        ->searchable()
                        ->required(),

                    Select::make('year')
                        ->label(__('hrppn.resources.leave_entitlement.fields.year'))
                        ->options(LeaveEntitlementResource::yearFilterOptions())
                        ->default((string) now()->year)
                        ->required(),

                    TextInput::make('entitled_days')
                        ->label(__('hrppn.resources.leave_entitlement.fields.entitled_days'))
                        ->numeric()
                        ->minValue(0)
                        ->step(0.5)
                        ->required(),
                ])
                ->action(function (array $data): void {
                    /** @var Employment $employment */
                    $employment = Employment::query()->findOrFail((int) $data['employment_id']);
                    $leaveTypeId = (int) $data['leave_type_id'];
                    $year = (int) $data['year'];
                    $entitledDays = round((float) $data['entitled_days'], 1);

                    LeaveEntitlement::query()->updateOrCreate(
                        [
                            'branch_id' => $employment->branch_id,
                            'employment_id' => $employment->getKey(),
                            'leave_type_id' => $leaveTypeId,
                            'year' => $year,
                        ],
                        [
                            'entitled_days' => $entitledDays,
                            'is_assigned' => true,
                        ],
                    );

                    Notification::make()
                        ->title(__('hrppn.resources.leave_entitlement.actions.manual_saved_notice'))
                        ->success()
                        ->send();
                }),

            Action::make('carry_forward')
                ->label(__('hrppn.resources.leave_entitlement.actions.carry_forward'))
                ->icon('heroicon-o-arrow-right-circle')
                ->color('warning')
                ->modalDescription(__('hrppn.resources.leave_entitlement.actions.carry_forward_desc'))
                ->schema(function (): array {
                    $defaultFrom = now()->month === 1 ? (int) now()->year - 1 : (int) now()->year;

                    return [
                        Select::make('from_year')
                            ->label(__('hrppn.resources.leave_entitlement.fields.from_year'))
                            ->options(LeaveEntitlementResource::yearFilterOptions())
                            ->default((string) $defaultFrom)
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (?string $state, Set $set): void {
                                if (is_numeric($state)) {
                                    $set('to_year', (string) ((int) $state + 1));
                                }
                            }),

                        Select::make('to_year')
                            ->label(__('hrppn.resources.leave_entitlement.fields.to_year'))
                            ->options(function (Get $get): array {
                                $from = is_numeric($get('from_year')) ? (int) $get('from_year') : (int) now()->year;
                                $to = $from + 1;

                                return LeaveEntitlementResource::yearFilterOptions() + [(string) $to => (string) $to];
                            })
                            ->default((string) ($defaultFrom + 1))
                            ->required(),
                    ];
                })
                ->action(function (array $data): void {
                    /** @var Branch|null $branch */
                    $branch = Filament::getTenant();
                    if ($branch === null) {
                        return;
                    }

                    $fromYear = (int) ($data['from_year'] ?? now()->year);
                    $toYear = (int) ($data['to_year'] ?? ($fromYear + 1));
                    $count = app(LeaveEntitlementService::class)->carryForwardYearEnd($branch, $fromYear, $toYear);

                    Notification::make()
                        ->title(__('hrppn.resources.leave_entitlement.actions.carried_forward_notice', ['count' => $count]))
                        ->success()
                        ->send();
                }),
        ];
    }
}
