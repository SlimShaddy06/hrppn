<?php

declare(strict_types=1);

namespace App\Filament\Resources\LeaveEntitlements;

use App\Enums\EmploymentStatus;
use App\Enums\HalfDayPeriod;
use App\Enums\SystemRole;
use App\Filament\Resources\LeaveEntitlements\Pages\ListLeaveEntitlements;
use App\Models\Employment;
use App\Models\LeaveApplication;
use App\Models\LeaveEntitlement;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\Leave\LeaveApplicationService;
use App\Services\Leave\LeaveDayCalculator;
use App\Services\Leave\LeaveEntitlementService;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use LogicException;

class LeaveEntitlementResource extends Resource
{
    protected static ?string $model = LeaveEntitlement::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-scale';

    protected static ?int $navigationSort = 15;

    public static function getModelLabel(): string
    {
        return __('hrppn.resources.leave_entitlement.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('hrppn.resources.leave_entitlement.plural');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('hrppn.nav.groups.leave');
    }

    public static function canViewAny(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();

        return parent::canViewAny()
            && $user !== null
            && ($user->isSuperAdmin() || $user->hasRole([SystemRole::HrPpn->value, SystemRole::BranchAdmin->value]));
    }

    public static function shouldRegisterNavigation(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();

        return $user !== null
            && static::canViewAny()
            && ($user->isSuperAdmin() || $user->hasRole([SystemRole::HrPpn->value, SystemRole::BranchAdmin->value]));
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /**
     * @return Builder<Model>
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['employment.employee', 'employment.branch', 'leaveType'])
            ->orderBy(
                Employment::query()
                    ->withoutGlobalScope('branch')
                    ->select('staff_no')
                    ->whereColumn('employments.id', 'leave_entitlements.employment_id')
                    ->limit(1),
            )
            ->orderBy('leave_type_id');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordAction('history')
            ->groups([
                Group::make('employment.staff_no')
                    ->label(__('hrppn.resources.leave_entitlement.groups.staff'))
                    ->getTitleFromRecordUsing(fn (LeaveEntitlement $record): string => "{$record->employment->staff_no} — {$record->employment->employee->full_name}")
                    ->collapsible(),
            ])
            ->columns([
                TextColumn::make('employment.staff_no')
                    ->label(__('hrppn.resources.leave_entitlement.fields.staff_no'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('employment.employee.full_name')
                    ->label(__('hrppn.resources.leave_entitlement.fields.employee_name'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('leaveType.localized_name')
                    ->label(__('hrppn.resources.leave_entitlement.fields.leave_type')),

                TextColumn::make('year')
                    ->label(__('hrppn.resources.leave_entitlement.fields.year'))
                    ->badge()
                    ->color('gray')
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('entitled_days')
                    ->label(__('hrppn.resources.leave_entitlement.fields.entitled_days'))
                    ->numeric(1)
                    ->alignCenter(),

                TextColumn::make('carried_forward_days')
                    ->label(__('hrppn.resources.leave_entitlement.fields.carried_forward_days'))
                    ->numeric(1)
                    ->alignCenter()
                    ->toggleable(),

                TextColumn::make('adjusted_days')
                    ->label(__('hrppn.resources.leave_entitlement.fields.adjusted_days'))
                    ->numeric(1)
                    ->alignCenter()
                    ->toggleable(),

                TextColumn::make('used_days')
                    ->label(__('hrppn.resources.leave_entitlement.fields.used_days'))
                    ->numeric(1)
                    ->alignCenter(),

                TextColumn::make('pending_days')
                    ->label(__('hrppn.resources.leave_entitlement.fields.pending_days'))
                    ->numeric(1)
                    ->alignCenter()
                    ->toggleable(),

                TextColumn::make('available_days')
                    ->label(__('hrppn.resources.leave_entitlement.fields.available_days'))
                    ->state(fn (LeaveEntitlement $record): string => number_format($record->available_days, 1))
                    ->badge()
                    ->color('success')
                    ->alignCenter(),

                ToggleColumn::make('is_assigned')
                    ->label(__('hrppn.resources.leave_entitlement.fields.is_assigned'))
                    ->disabled(fn (LeaveEntitlement $record): bool => $record->leaveType->code === 'AL' || ! Gate::allows('update', $record))
                    ->tooltip(fn (LeaveEntitlement $record): ?string => $record->leaveType->code === 'AL'
                        ? __('hrppn.resources.leave_entitlement.fields.always_visible_al')
                        : null)
                    ->alignCenter(),
            ])
            ->filters([
                SelectFilter::make('employment_id')
                    ->label(__('hrppn.resources.leave_entitlement.fields.employee'))
                    ->relationship(
                        'employment',
                        'staff_no',
                        modifyQueryUsing: fn (Builder $query): Builder => $query
                            ->with('employee')
                            ->where('is_archived', false)
                            ->where('status', EmploymentStatus::Active->value)
                            ->orderBy('staff_no'),
                    )
                    ->getOptionLabelFromRecordUsing(fn (Employment $record): string => "{$record->staff_no} — {$record->employee->full_name}")
                    ->searchable()
                    ->preload(),
                SelectFilter::make('year')
                    ->label(__('hrppn.resources.leave_entitlement.fields.year'))
                    ->options(static fn (): array => static::yearFilterOptions())
                    ->default((string) now()->year),
                SelectFilter::make('leave_type_id')
                    ->label(__('hrppn.resources.leave_entitlement.fields.leave_type'))
                    ->relationship('leaveType', 'name_ms')
                    ->getOptionLabelFromRecordUsing(fn (LeaveType $record): string => $record->localized_name),
            ])
            ->recordActions([
                Action::make('history')
                    ->label(__('hrppn.resources.leave_entitlement.actions.history'))
                    ->icon('heroicon-o-list-bullet')
                    ->color('info')
                    ->modalHeading(fn (LeaveEntitlement $record): string => "{$record->employment->employee->full_name} — {$record->leaveType->localized_name} ({$record->year})")
                    ->modalWidth(Width::FourExtraLarge)
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel(__('hrppn.resources.claim.actions.close'))
                    ->modalContent(function (LeaveEntitlement $record): View {
                        $record->loadMissing(['employment.employee', 'leaveType', 'adjustments.adjuster']);

                        $applications = LeaveApplication::query()
                            ->withoutGlobalScope('branch')
                            ->with('reviewer')
                            ->where('employment_id', $record->employment_id)
                            ->where('leave_type_id', $record->leave_type_id)
                            ->whereBetween('start_date', ["{$record->year}-01-01", "{$record->year}-12-31"])
                            ->orderByDesc('start_date')
                            ->get();

                        return view('filament.leave-entitlements.partials.history-modal', [
                            'entitlement' => $record,
                            'applications' => $applications,
                            'adjustments' => $record->adjustments,
                        ]);
                    }),

                Action::make('adjust')
                    ->label(__('hrppn.resources.leave_entitlement.actions.adjust'))
                    ->icon('heroicon-o-calendar-days')
                    ->modalHeading(fn (LeaveEntitlement $record): string => "{$record->employment->employee->full_name} — {$record->leaveType->localized_name}")
                    ->modalDescription(fn (LeaveEntitlement $record): string => __('hrppn.resources.leave_entitlement.fields.current_balance_summary', [
                        'days' => number_format($record->available_days, 1),
                        'year' => $record->year,
                    ]))
                    ->visible(fn (LeaveEntitlement $record): bool => Gate::allows('adjust', $record))
                    ->schema([
                        Radio::make('mode')
                            ->label(__('hrppn.resources.leave_entitlement.fields.adjust_mode'))
                            ->options([
                                'deduct' => __('hrppn.resources.leave_entitlement.fields.mode_deduct'),
                                'add' => __('hrppn.resources.leave_entitlement.fields.mode_add'),
                            ])
                            ->default('deduct')
                            ->inline()
                            ->required()
                            ->live(),

                        DatePicker::make('start_date')
                            ->label(__('hrppn.resources.leave_application.fields.start_date'))
                            ->default(fn (LeaveEntitlement $record): string => $record->year === (int) now()->year
                                ? now()->toDateString()
                                : "{$record->year}-01-01")
                            ->minDate(fn (LeaveEntitlement $record): string => "{$record->year}-01-01")
                            ->maxDate(fn (LeaveEntitlement $record): string => "{$record->year}-12-31")
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                                if ($state === null || $state === '') {
                                    return;
                                }

                                $end = $get('end_date');
                                if (! is_string($end) || $end === '' || $end < $state) {
                                    $set('end_date', $state);
                                }
                            }),

                        DatePicker::make('end_date')
                            ->label(__('hrppn.resources.leave_application.fields.end_date'))
                            ->default(fn (LeaveEntitlement $record): string => $record->year === (int) now()->year
                                ? now()->toDateString()
                                : "{$record->year}-01-01")
                            ->minDate(fn (LeaveEntitlement $record, Get $get): string => is_string($get('start_date')) && $get('start_date') !== ''
                                ? $get('start_date')
                                : "{$record->year}-01-01")
                            ->maxDate(fn (LeaveEntitlement $record): string => "{$record->year}-12-31")
                            ->required()
                            ->live(),

                        Toggle::make('is_half_day')
                            ->label(__('hrppn.resources.leave_application.fields.is_half_day'))
                            ->default(false)
                            ->live()
                            ->visible(function (LeaveEntitlement $record, Get $get): bool {
                                $start = $get('start_date');
                                $end = $get('end_date');

                                return $record->leaveType->allow_half_day
                                    && is_string($start)
                                    && is_string($end)
                                    && $start !== ''
                                    && $start === $end;
                            }),

                        Select::make('half_day_period')
                            ->label(__('hrppn.resources.leave_application.fields.half_day_period'))
                            ->options(HalfDayPeriod::options())
                            ->default(HalfDayPeriod::Morning->value)
                            ->visible(fn (Get $get): bool => (bool) ($get('is_half_day') ?? false)),

                        TextEntry::make('days_preview')
                            ->label(__('hrppn.resources.leave_entitlement.fields.calculated_days'))
                            ->badge()
                            ->color(fn (Get $get): string => ($get('mode') ?? 'deduct') === 'add' ? 'success' : 'primary')
                            ->state(function (LeaveEntitlement $record, Get $get): string {
                                $startRaw = $get('start_date');
                                $endRaw = $get('end_date');
                                if (! is_string($startRaw) || ! is_string($endRaw) || $startRaw === '' || $endRaw === '') {
                                    return '-';
                                }

                                $start = CarbonImmutable::parse($startRaw);
                                $end = CarbonImmutable::parse($endRaw);
                                $mode = (string) ($get('mode') ?? 'deduct');
                                $isHalfDay = (bool) ($get('is_half_day') ?? false)
                                    && $record->leaveType->allow_half_day
                                    && $start->isSameDay($end);

                                $days = static::calculateSelectedDays($record, $mode, $start, $end, $isHalfDay);

                                if ($days <= 0) {
                                    return __('hrppn.resources.leave_entitlement.fields.zero_working_days');
                                }

                                $after = $mode === 'add'
                                    ? round($record->available_days + $days, 1)
                                    : round($record->available_days - $days, 1);

                                return __('hrppn.resources.leave_entitlement.fields.days_preview_summary', [
                                    'days' => number_format($days, 1),
                                    'before' => number_format($record->available_days, 1),
                                    'after' => number_format($after, 1),
                                ]);
                            }),

                        Textarea::make('reason')
                            ->label(__('hrppn.resources.leave_entitlement.fields.adjust_reason'))
                            ->placeholder(__('hrppn.resources.leave_entitlement.fields.adjust_reason_placeholder'))
                            ->rows(2)
                            ->required()
                            ->maxLength(255),
                    ])
                    ->action(function (LeaveEntitlement $record, array $data): void {
                        /** @var User $actor */
                        $actor = Auth::user();
                        $mode = (string) ($data['mode'] ?? 'deduct');
                        $start = CarbonImmutable::parse((string) $data['start_date']);
                        $end = CarbonImmutable::parse((string) $data['end_date']);
                        $reason = trim((string) $data['reason']);
                        $isHalfDay = (bool) ($data['is_half_day'] ?? false)
                            && $record->leaveType->allow_half_day
                            && $start->isSameDay($end);

                        try {
                            if ($mode === 'add') {
                                $days = static::calculateSelectedDays($record, 'add', $start, $end, $isHalfDay);
                                if ($days <= 0) {
                                    throw new LogicException(__('hrppn.errors.leave_invalid_dates'));
                                }

                                $dateLabel = $start->isSameDay($end)
                                    ? $start->format('d/m/Y')
                                    : "{$start->format('d/m/Y')} - {$end->format('d/m/Y')}";

                                app(LeaveEntitlementService::class)->adjustBalance(
                                    entitlement: $record,
                                    delta: $days,
                                    reason: "[{$dateLabel}] {$reason}",
                                    actor: $actor,
                                );

                                Notification::make()
                                    ->title(__('hrppn.resources.leave_entitlement.actions.adjusted_notice'))
                                    ->success()
                                    ->send();

                                return;
                            }

                            $halfDayPeriod = $isHalfDay && isset($data['half_day_period'])
                                ? HalfDayPeriod::tryFrom((string) $data['half_day_period'])
                                : null;

                            app(LeaveApplicationService::class)->recordApprovedLeave(
                                employment: $record->employment,
                                leaveTypeId: $record->leave_type_id,
                                startDate: $start,
                                endDate: $end,
                                reason: $reason,
                                reviewer: $actor,
                                isHalfDay: $isHalfDay,
                                halfDayPeriod: $halfDayPeriod,
                            );

                            Notification::make()
                                ->title(__('hrppn.resources.leave_entitlement.actions.leave_recorded_notice'))
                                ->success()
                                ->send();
                        } catch (LogicException $e) {
                            Notification::make()
                                ->title($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
            ]);
    }

    protected static function calculateSelectedDays(
        LeaveEntitlement $record,
        string $mode,
        CarbonImmutable $start,
        CarbonImmutable $end,
        bool $isHalfDay,
    ): float {
        if ($end->lt($start)) {
            return 0.0;
        }

        if ($mode === 'add') {
            if ($isHalfDay) {
                return 0.5;
            }

            return (float) ($start->diffInDays($end) + 1);
        }

        return app(LeaveDayCalculator::class)->calculateDays(
            $record->employment->branch,
            $record->leaveType,
            $start,
            $end,
            $isHalfDay,
        );
    }

    /**
     * @return array<int|string, string>
     */
    public static function yearFilterOptions(): array
    {
        $currentYear = (int) now()->year;
        $existingYears = LeaveEntitlement::query()
            ->distinct()
            ->pluck('year')
            ->map(static fn (mixed $year): int => (int) $year)
            ->all();

        $years = collect([
            $currentYear - 2,
            $currentYear - 1,
            $currentYear,
            $currentYear + 1,
            ...$existingYears,
        ])
            ->unique()
            ->sortDesc()
            ->values();

        $options = [];
        foreach ($years as $year) {
            $options[(string) $year] = (string) $year;
        }

        return $options;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLeaveEntitlements::route('/'),
        ];
    }
}
