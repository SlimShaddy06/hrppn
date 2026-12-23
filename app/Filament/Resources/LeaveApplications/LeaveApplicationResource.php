<?php

declare(strict_types=1);

namespace App\Filament\Resources\LeaveApplications;

use App\Enums\EmploymentStatus;
use App\Enums\HalfDayPeriod;
use App\Enums\LeaveStatus;
use App\Enums\SystemRole;
use App\Filament\Resources\LeaveApplications\Pages\CreateLeaveApplication;
use App\Filament\Resources\LeaveApplications\Pages\ListLeaveApplications;
use App\Filament\Resources\LeaveEntitlements\LeaveEntitlementResource;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employment;
use App\Models\LeaveApplication;
use App\Models\LeaveEntitlement;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\Leave\LeaveApplicationService;
use App\Services\Leave\LeaveDayCalculator;
use App\Support\BranchContext;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\TextSize;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use LogicException;
use Throwable;

class LeaveApplicationResource extends Resource
{
    protected static ?string $model = LeaveApplication::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static ?int $navigationSort = 14;

    public static function getModelLabel(): string
    {
        return __('hrppn.resources.leave_application.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('hrppn.resources.leave_application.plural');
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

    /**
     * @return Builder<Model>
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with([
            'employment:id,branch_id,employee_id,department_id,staff_no',
            'employment.department:id,name_ms,name_en',
            'employment.leaveEntitlements:id,employment_id,leave_type_id,year,entitled_days,carried_forward_days,adjusted_days,used_days,pending_days,is_assigned',
            'employment.leaveEntitlements.leaveType:id,code,name_ms,name_en,is_paid',
            'employee:id,full_name',
            'leaveType:id,code,name_ms,name_en,is_paid',
            'reviewer:id,name',
        ]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('hrppn.resources.leave_application.label'))
                    ->columns(2)
                    ->schema([
                        Select::make('employment_id')
                            ->label(__('hrppn.resources.leave_application.fields.employee'))
                            ->relationship(
                                'employment',
                                'staff_no',
                                modifyQueryUsing: fn (Builder $query): Builder => $query
                                    ->with('employee:id,full_name')
                                    ->where('is_archived', false)
                                    ->where('status', EmploymentStatus::Active->value),
                            )
                            ->getOptionLabelFromRecordUsing(fn (Employment $record): string => "{$record->staff_no} — {$record->employee->full_name}")
                            ->required()
                            ->searchable()
                            ->preload()
                            ->live(),

                        Select::make('leave_type_id')
                            ->label(__('hrppn.resources.leave_application.fields.leave_type'))
                            ->relationship(
                                'leaveType',
                                'name_ms',
                                modifyQueryUsing: fn (Builder $query): Builder => $query->where('is_active', true),
                            )
                            ->getOptionLabelFromRecordUsing(fn (LeaveType $record): string => $record->localized_name)
                            ->required()
                            ->searchable()
                            ->preload()
                            ->live(),

                        DatePicker::make('start_date')
                            ->label(__('hrppn.resources.leave_application.fields.start_date'))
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
                            ->required()
                            ->live(),

                        Toggle::make('is_half_day')
                            ->label(__('hrppn.resources.leave_application.fields.is_half_day'))
                            ->default(false)
                            ->live(),

                        Select::make('half_day_period')
                            ->label(__('hrppn.resources.leave_application.fields.half_day_period'))
                            ->options(HalfDayPeriod::options())
                            ->default(HalfDayPeriod::Morning->value)
                            ->visible(fn (Get $get): bool => (bool) $get('is_half_day')),

                        TextEntry::make('staff_balance_preview')
                            ->label(__('hrppn.resources.leave_application.fields.staff_balance_preview'))
                            ->badge()
                            ->color(fn (Get $get): string => static::resolveFormBalancePreview($get)['color'])
                            ->state(fn (Get $get): string => static::resolveFormBalancePreview($get)['text'])
                            ->columnSpanFull(),

                        Textarea::make('reason')
                            ->label(__('hrppn.resources.leave_application.fields.reason'))
                            ->required()
                            ->rows(2)
                            ->columnSpanFull(),

                        FileUpload::make('supporting_document_path')
                            ->label(__('hrppn.resources.leave_application.fields.supporting_document'))
                            ->disk('private')
                            ->directory('leave-documents')
                            ->visibility('private')
                            ->acceptedFileTypes(['application/pdf', 'image/*'])
                            ->maxSize(5120)
                            ->helperText(function (Get $get): string {
                                $branch = static::resolveCurrentBranch();
                                $start = $get('start_date');
                                $end = $get('end_date');
                                $typeId = $get('leave_type_id');
                                if ($branch === null || ! is_string($start) || $start === '' || ! is_string($end) || $end === '' || ! is_numeric($typeId)) {
                                    return '';
                                }

                                /** @var LeaveType|null $type */
                                $type = LeaveType::query()->find((int) $typeId);
                                if ($type === null) {
                                    return '';
                                }

                                try {
                                    $days = app(LeaveDayCalculator::class)->calculateDays(
                                        $branch,
                                        $type,
                                        CarbonImmutable::parse($start),
                                        CarbonImmutable::parse($end),
                                        (bool) $get('is_half_day'),
                                    );
                                } catch (Throwable) {
                                    return '';
                                }

                                return __('hrppn.resources.leave_application.fields.days_count').': '.number_format($days, 1);
                            })
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        $compactHeader = ['class' => 'px-2.5 py-2 text-[11px] font-semibold uppercase tracking-wide'];
        $compactCell = ['class' => 'px-2.5 py-2 text-xs align-top'];
        $dateFormat = (string) config('hrppn.formatting.date', 'd/m/Y');

        return $table
            ->defaultSort('applied_at', 'desc')
            ->recordAction('details')
            ->columns([
                TextColumn::make('employee.full_name')
                    ->label(__('hrppn.resources.leave_application.fields.employee'))
                    ->size(TextSize::ExtraSmall)
                    ->weight('semibold')
                    ->color('primary')
                    ->tooltip(__('hrppn.resources.leave_application.history_modal.tooltip'))
                    ->action(
                        Action::make('staff_leave_history')
                            ->modalHeading(fn (LeaveApplication $record): string => __('hrppn.resources.leave_application.history_modal.heading', [
                                'name' => $record->employee->full_name,
                                'staff_no' => $record->employment->staff_no,
                            ]))
                            ->modalWidth(Width::FiveExtraLarge)
                            ->modalSubmitAction(false)
                            ->modalCancelActionLabel(__('hrppn.resources.claim.actions.close'))
                            ->modalContent(function (LeaveApplication $record): View {
                                $record->loadMissing([
                                    'employment:id,branch_id,employee_id,department_id,staff_no',
                                    'employment.employee:id,full_name',
                                    'employment.department:id,name_ms,name_en',
                                ]);

                                $allEntitlements = LeaveEntitlement::query()
                                    ->withoutGlobalScope('branch')
                                    ->with('leaveType:id,code,name_ms,name_en,is_paid')
                                    ->where('employment_id', $record->employment_id)
                                    ->orderByDesc('year')
                                    ->orderBy('leave_type_id')
                                    ->get();

                                $allApplications = LeaveApplication::query()
                                    ->withoutGlobalScope('branch')
                                    ->with([
                                        'leaveType:id,code,name_ms,name_en,is_paid',
                                        'reviewer:id,name',
                                    ])
                                    ->where('employment_id', $record->employment_id)
                                    ->orderByDesc('start_date')
                                    ->orderByDesc('id')
                                    ->get();

                                $entitlementsByYear = $allEntitlements->groupBy('year');
                                $applicationsByYear = $allApplications->groupBy(fn (LeaveApplication $app): int => $app->start_date->year);

                                $years = collect([
                                    $record->start_date->year,
                                    (int) now()->year,
                                    ...$entitlementsByYear->keys()->all(),
                                    ...$applicationsByYear->keys()->all(),
                                ])
                                    ->map(static fn (mixed $year): int => (int) $year)
                                    ->unique()
                                    ->sortDesc()
                                    ->values()
                                    ->all();

                                return view('filament.leave-applications.partials.staff-history-modal', [
                                    'employment' => $record->employment,
                                    'years' => $years,
                                    'defaultYear' => $record->start_date->year,
                                    'entitlementsByYear' => $entitlementsByYear,
                                    'applicationsByYear' => $applicationsByYear,
                                    'allApplications' => $allApplications,
                                ]);
                            }),
                    )
                    ->description(function (LeaveApplication $record): string {
                        $department = $record->employment->department?->localized_name;

                        return $department !== null && $department !== ''
                            ? "{$record->employment->staff_no} · {$department}"
                            : $record->employment->staff_no;
                    })
                    ->wrap()
                    ->extraHeaderAttributes($compactHeader)
                    ->extraCellAttributes($compactCell)
                    ->searchable(['employees.full_name', 'employments.staff_no'])
                    ->sortable(),

                TextColumn::make('leaveType.localized_name')
                    ->label(__('hrppn.resources.leave_application.fields.leave_type'))
                    ->size(TextSize::ExtraSmall)
                    ->weight('medium')
                    ->description(fn (LeaveApplication $record): string => Str::limit($record->reason, 42))
                    ->tooltip(fn (LeaveApplication $record): string => $record->reason)
                    ->wrap()
                    ->extraHeaderAttributes($compactHeader)
                    ->extraCellAttributes($compactCell),

                TextColumn::make('start_date')
                    ->label(__('hrppn.resources.leave_application.fields.date_range'))
                    ->size(TextSize::ExtraSmall)
                    ->state(function (LeaveApplication $record) use ($dateFormat): string {
                        if ($record->start_date->isSameDay($record->end_date)) {
                            return $record->start_date->format($dateFormat);
                        }

                        return $record->start_date->format($dateFormat).' – '.$record->end_date->format($dateFormat);
                    })
                    ->description(function (LeaveApplication $record) use ($dateFormat): string {
                        if ($record->is_half_day) {
                            $period = $record->half_day_period?->getLabel() ?? '0.5';

                            return __('hrppn.resources.leave_application.fields.is_half_day')." ({$period})";
                        }

                        return __('hrppn.resources.leave_application.fields.applied_at').': '.$record->applied_at->timezone('Asia/Kuala_Lumpur')->format($dateFormat);
                    })
                    ->extraHeaderAttributes($compactHeader)
                    ->extraCellAttributes($compactCell)
                    ->sortable(),

                TextColumn::make('days_count')
                    ->label(__('hrppn.resources.leave_application.fields.days_count'))
                    ->size(TextSize::ExtraSmall)
                    ->numeric(1)
                    ->badge()
                    ->color('primary')
                    ->alignCenter()
                    ->extraHeaderAttributes($compactHeader)
                    ->extraCellAttributes($compactCell),

                TextColumn::make('balance_display')
                    ->label(__('hrppn.resources.leave_application.fields.balance'))
                    ->size(TextSize::ExtraSmall)
                    ->badge()
                    ->state(fn (LeaveApplication $record): string => static::formatRecordBalance($record)['text'])
                    ->color(fn (LeaveApplication $record): string => static::formatRecordBalance($record)['color'])
                    ->description(fn (LeaveApplication $record): ?string => static::formatRecordBalance($record)['description'])
                    ->alignCenter()
                    ->extraHeaderAttributes($compactHeader)
                    ->extraCellAttributes($compactCell),

                TextColumn::make('status')
                    ->label(__('hrppn.resources.leave_application.fields.status'))
                    ->size(TextSize::ExtraSmall)
                    ->badge()
                    ->color(fn (LeaveStatus $state): string => $state->getColor())
                    ->description(fn (LeaveApplication $record): ?string => $record->reviewer !== null
                        ? $record->reviewer->name
                        : null)
                    ->extraHeaderAttributes($compactHeader)
                    ->extraCellAttributes($compactCell),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('hrppn.resources.leave_application.fields.status'))
                    ->options(LeaveStatus::options()),

                SelectFilter::make('department_id')
                    ->label(__('hrppn.resources.leave_application.fields.department'))
                    ->options(fn (): array => Department::query()
                        ->where('is_active', true)
                        ->orderBy('name_ms')
                        ->get()
                        ->mapWithKeys(fn (Department $department): array => [$department->getKey() => $department->localized_name])
                        ->all())
                    ->searchable()
                    ->preload()
                    ->query(function (Builder $query, array $data): Builder {
                        $departmentId = $data['value'] ?? null;
                        if (! is_numeric($departmentId)) {
                            return $query;
                        }

                        return $query->whereHas('employment', fn (Builder $q): Builder => $q->where('department_id', (int) $departmentId));
                    }),

                SelectFilter::make('leave_type_id')
                    ->label(__('hrppn.resources.leave_application.fields.leave_type'))
                    ->relationship('leaveType', 'name_ms')
                    ->getOptionLabelFromRecordUsing(fn (LeaveType $record): string => $record->localized_name),

                SelectFilter::make('year')
                    ->label(__('hrppn.resources.leave_application.filters.year'))
                    ->options(fn (): array => LeaveEntitlementResource::yearFilterOptions())
                    ->query(function (Builder $query, array $data): Builder {
                        $year = $data['value'] ?? null;
                        if (! is_numeric($year)) {
                            return $query;
                        }

                        $y = (int) $year;

                        return $query->whereBetween('start_date', ["{$y}-01-01", "{$y}-12-31"]);
                    }),

                Filter::make('date_range')
                    ->schema([
                        DatePicker::make('date_from')
                            ->label(__('hrppn.resources.leave_application.filters.date_from')),
                        DatePicker::make('date_until')
                            ->label(__('hrppn.resources.leave_application.filters.date_until')),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                is_string($data['date_from'] ?? null) && $data['date_from'] !== '',
                                fn (Builder $q): Builder => $q->whereDate('start_date', '>=', (string) $data['date_from']),
                            )
                            ->when(
                                is_string($data['date_until'] ?? null) && $data['date_until'] !== '',
                                fn (Builder $q): Builder => $q->whereDate('end_date', '<=', (string) $data['date_until']),
                            );
                    })
                    ->indicateUsing(function (array $data) use ($dateFormat): array {
                        $indicators = [];
                        if (is_string($data['date_from'] ?? null) && $data['date_from'] !== '') {
                            $indicators[] = __('hrppn.resources.leave_application.filters.date_from').': '.CarbonImmutable::parse((string) $data['date_from'])->format($dateFormat);
                        }
                        if (is_string($data['date_until'] ?? null) && $data['date_until'] !== '') {
                            $indicators[] = __('hrppn.resources.leave_application.filters.date_until').': '.CarbonImmutable::parse((string) $data['date_until'])->format($dateFormat);
                        }

                        return $indicators;
                    }),
            ])
            ->recordActions([
                Action::make('details')
                    ->label(__('hrppn.resources.leave_application.actions.details'))
                    ->icon('heroicon-o-eye')
                    ->color('info')
                    ->iconButton()
                    ->tooltip(__('hrppn.resources.leave_application.actions.details'))
                    ->modalHeading(fn (LeaveApplication $record): string => "{$record->employee->full_name} — {$record->leaveType->localized_name}")
                    ->modalWidth(Width::FourExtraLarge)
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel(__('hrppn.resources.claim.actions.close'))
                    ->modalContent(function (LeaveApplication $record): View {
                        $record->loadMissing([
                            'employee:id,full_name',
                            'employment:id,branch_id,employee_id,department_id,staff_no',
                            'employment.department:id,name_ms,name_en',
                            'leaveType:id,code,name_ms,name_en,is_paid',
                            'reviewer:id,name',
                        ]);

                        $year = $record->start_date->year;
                        $entitlements = LeaveEntitlement::query()
                            ->withoutGlobalScope('branch')
                            ->with('leaveType:id,code,name_ms,name_en,is_paid')
                            ->where('employment_id', $record->employment_id)
                            ->where('year', $year)
                            ->orderBy('leave_type_id')
                            ->get();

                        $documentUrl = $record->supporting_document_path !== null
                            ? URL::temporarySignedRoute('leave-applications.document', now()->addMinutes(15), ['application' => $record->getKey()])
                            : null;

                        return view('filament.leave-applications.partials.details-modal', [
                            'application' => $record,
                            'year' => $year,
                            'entitlements' => $entitlements,
                            'documentUrl' => $documentUrl,
                        ]);
                    }),

                Action::make('download_document')
                    ->label(__('hrppn.resources.leave_application.actions.download_document'))
                    ->icon('heroicon-o-paper-clip')
                    ->color('gray')
                    ->iconButton()
                    ->tooltip(__('hrppn.resources.leave_application.actions.download_document'))
                    ->visible(fn (LeaveApplication $record): bool => $record->supporting_document_path !== null)
                    ->url(fn (LeaveApplication $record): string => URL::temporarySignedRoute(
                        'leave-applications.document',
                        now()->addMinutes(15),
                        ['application' => $record->getKey()],
                    ))
                    ->openUrlInNewTab(),

                Action::make('approve')
                    ->label(__('hrppn.resources.leave_application.actions.approve'))
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->iconButton()
                    ->tooltip(__('hrppn.resources.leave_application.actions.approve'))
                    ->visible(fn (LeaveApplication $record): bool => $record->status === LeaveStatus::Pending && Gate::allows('approve', $record))
                    ->modalHeading(fn (LeaveApplication $record): string => __('hrppn.resources.leave_application.actions.approve').' — '.$record->employee->full_name)
                    ->modalDescription(function (LeaveApplication $record) use ($dateFormat): string {
                        $dates = $record->start_date->isSameDay($record->end_date)
                            ? $record->start_date->format($dateFormat)
                            : $record->start_date->format($dateFormat).' – '.$record->end_date->format($dateFormat);

                        return __('hrppn.resources.leave_application.actions.approve_confirm', [
                            'name' => $record->employee->full_name,
                            'type' => $record->leaveType->localized_name,
                            'dates' => $dates,
                            'days' => number_format($record->days_count, 1),
                            'balance' => static::formatRecordBalance($record)['text'],
                        ]);
                    })
                    ->schema([
                        Textarea::make('decision_notes')
                            ->label(__('hrppn.resources.leave_application.fields.decision_notes'))
                            ->rows(2),
                    ])
                    ->action(function (LeaveApplication $record, array $data): void {
                        try {
                            /** @var User $actor */
                            $actor = Auth::user();
                            $notes = isset($data['decision_notes']) && trim((string) $data['decision_notes']) !== ''
                                ? trim((string) $data['decision_notes'])
                                : null;

                            app(LeaveApplicationService::class)->approve(
                                application: $record,
                                reviewer: $actor,
                                notes: $notes,
                            );

                            Notification::make()
                                ->title(__('hrppn.resources.leave_application.actions.approved_notice'))
                                ->success()
                                ->send();
                        } catch (LogicException $e) {
                            Notification::make()
                                ->title($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),

                Action::make('reject')
                    ->label(__('hrppn.resources.leave_application.actions.reject'))
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->iconButton()
                    ->tooltip(__('hrppn.resources.leave_application.actions.reject'))
                    ->visible(fn (LeaveApplication $record): bool => $record->status === LeaveStatus::Pending && Gate::allows('approve', $record))
                    ->modalHeading(fn (LeaveApplication $record): string => __('hrppn.resources.leave_application.actions.reject').' — '.$record->employee->full_name)
                    ->schema([
                        Textarea::make('decision_notes')
                            ->label(__('hrppn.resources.leave_application.fields.decision_notes'))
                            ->required()
                            ->rows(2),
                    ])
                    ->action(function (LeaveApplication $record, array $data): void {
                        try {
                            /** @var User $actor */
                            $actor = Auth::user();
                            app(LeaveApplicationService::class)->reject(
                                application: $record,
                                reviewer: $actor,
                                notes: trim((string) $data['decision_notes']),
                            );

                            Notification::make()
                                ->title(__('hrppn.resources.leave_application.actions.rejected_notice'))
                                ->warning()
                                ->send();
                        } catch (LogicException $e) {
                            Notification::make()
                                ->title($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),

                Action::make('cancel')
                    ->label(__('hrppn.resources.leave_application.actions.cancel'))
                    ->icon('heroicon-o-no-symbol')
                    ->color('gray')
                    ->iconButton()
                    ->tooltip(__('hrppn.resources.leave_application.actions.cancel'))
                    ->requiresConfirmation()
                    ->modalHeading(fn (LeaveApplication $record): string => __('hrppn.resources.leave_application.actions.cancel').' — '.$record->employee->full_name)
                    ->visible(fn (LeaveApplication $record): bool => in_array($record->status, [LeaveStatus::Pending, LeaveStatus::Approved], true)
                        && Gate::allows('delete', $record))
                    ->schema([
                        Textarea::make('decision_notes')
                            ->label(__('hrppn.resources.leave_application.fields.decision_notes'))
                            ->placeholder(__('hrppn.resources.leave_application.actions.cancel_notes_placeholder'))
                            ->rows(2),
                    ])
                    ->action(function (LeaveApplication $record, array $data): void {
                        try {
                            /** @var User $actor */
                            $actor = Auth::user();
                            $notes = isset($data['decision_notes']) && trim((string) $data['decision_notes']) !== ''
                                ? trim((string) $data['decision_notes'])
                                : null;

                            app(LeaveApplicationService::class)->cancel($record, $actor, $notes);

                            Notification::make()
                                ->title(__('hrppn.resources.leave_application.actions.cancelled_notice'))
                                ->success()
                                ->send();
                        } catch (LogicException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('approve_selected')
                        ->label(__('hrppn.resources.leave_application.actions.approve_selected'))
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->requiresConfirmation()
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records): void {
                            /** @var User $actor */
                            $actor = Auth::user();
                            $service = app(LeaveApplicationService::class);
                            $approved = 0;

                            foreach ($records as $record) {
                                if (! $record instanceof LeaveApplication) {
                                    continue;
                                }
                                if ($record->status !== LeaveStatus::Pending || ! Gate::allows('approve', $record)) {
                                    continue;
                                }

                                try {
                                    $service->approve($record, $actor);
                                    $approved++;
                                } catch (LogicException) {
                                    // Skip records whose status changed concurrently.
                                }
                            }

                            Notification::make()
                                ->title(__('hrppn.resources.leave_application.actions.bulk_approved_notice', ['count' => $approved]))
                                ->success()
                                ->send();
                        }),

                    BulkAction::make('reject_selected')
                        ->label(__('hrppn.resources.leave_application.actions.reject_selected'))
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->deselectRecordsAfterCompletion()
                        ->schema([
                            Textarea::make('decision_notes')
                                ->label(__('hrppn.resources.leave_application.fields.decision_notes'))
                                ->required()
                                ->rows(2),
                        ])
                        ->action(function (Collection $records, array $data): void {
                            /** @var User $actor */
                            $actor = Auth::user();
                            $service = app(LeaveApplicationService::class);
                            $notes = trim((string) $data['decision_notes']);
                            $rejected = 0;

                            foreach ($records as $record) {
                                if (! $record instanceof LeaveApplication) {
                                    continue;
                                }
                                if ($record->status !== LeaveStatus::Pending || ! Gate::allows('approve', $record)) {
                                    continue;
                                }

                                try {
                                    $service->reject($record, $actor, $notes);
                                    $rejected++;
                                } catch (LogicException) {
                                    // Skip records whose status changed concurrently.
                                }
                            }

                            Notification::make()
                                ->title(__('hrppn.resources.leave_application.actions.bulk_rejected_notice', ['count' => $rejected]))
                                ->warning()
                                ->send();
                        }),
                ]),
            ]);
    }

    /**
     * @return array{text: string, color: string, description: string|null}
     */
    protected static function formatRecordBalance(LeaveApplication $record): array
    {
        $year = $record->start_date->year;
        /** @var LeaveEntitlement|null $entitlement */
        $entitlement = $record->employment->leaveEntitlements
            ->first(fn (LeaveEntitlement $ent): bool => $ent->leave_type_id === $record->leave_type_id && $ent->year === $year);

        if ($entitlement === null) {
            if (! $record->leaveType->is_paid) {
                return [
                    'text' => __('hrppn.resources.leave_application.fields.balance_unlimited'),
                    'color' => 'gray',
                    'description' => null,
                ];
            }

            return ['text' => '-', 'color' => 'gray', 'description' => null];
        }

        if (! $record->leaveType->is_paid && $entitlement->entitled_days <= 0) {
            return [
                'text' => __('hrppn.resources.leave_application.fields.balance_unlimited'),
                'color' => 'gray',
                'description' => null,
            ];
        }

        $available = $entitlement->available_days;
        $totalQuota = round($entitlement->entitled_days + $entitlement->carried_forward_days + $entitlement->adjusted_days, 1);

        $color = match (true) {
            $available < 0 => 'danger',
            $available == 0.0 => 'warning',
            default => 'success',
        };

        return [
            'text' => __('hrppn.resources.my_leave.balance_summary', [
                'available' => number_format($available, 1),
                'total' => number_format($totalQuota, 1),
            ]),
            'color' => $color,
            'description' => $entitlement->pending_days > 0
                ? __('hrppn.resources.leave_entitlement.fields.pending_days').': '.number_format($entitlement->pending_days, 1)
                : null,
        ];
    }

    /**
     * @return array{text: string, color: string}
     */
    protected static function resolveFormBalancePreview(Get $get): array
    {
        $empId = $get('employment_id');
        $typeId = $get('leave_type_id');
        if (! is_numeric($empId) || ! is_numeric($typeId)) {
            return ['text' => '-', 'color' => 'gray'];
        }

        $startRaw = $get('start_date');
        $endRaw = $get('end_date');
        $year = (int) now()->year;

        if (is_string($startRaw) && $startRaw !== '') {
            try {
                $year = CarbonImmutable::parse($startRaw)->year;
            } catch (Throwable) {
                $year = (int) now()->year;
            }
        }

        /** @var LeaveType|null $leaveType */
        $leaveType = LeaveType::query()->find((int) $typeId);
        if ($leaveType === null) {
            return ['text' => '-', 'color' => 'gray'];
        }

        /** @var LeaveEntitlement|null $entitlement */
        $entitlement = LeaveEntitlement::query()
            ->withoutGlobalScope('branch')
            ->where('employment_id', (int) $empId)
            ->where('leave_type_id', (int) $typeId)
            ->where('year', $year)
            ->first();

        if ($entitlement === null) {
            return ! $leaveType->is_paid
                ? ['text' => __('hrppn.resources.my_leave.unpaid_no_quota'), 'color' => 'gray']
                : ['text' => '-', 'color' => 'gray'];
        }

        if (! $leaveType->is_paid && $entitlement->entitled_days <= 0) {
            return ['text' => __('hrppn.resources.my_leave.unpaid_no_quota'), 'color' => 'gray'];
        }

        $available = $entitlement->available_days;
        $branch = static::resolveCurrentBranch();

        if ($branch !== null && is_string($startRaw) && $startRaw !== '' && is_string($endRaw) && $endRaw !== '') {
            try {
                $days = app(LeaveDayCalculator::class)->calculateDays(
                    $branch,
                    $leaveType,
                    CarbonImmutable::parse($startRaw),
                    CarbonImmutable::parse($endRaw),
                    (bool) $get('is_half_day'),
                );

                if ($days > 0) {
                    $after = round($available - $days, 1);

                    return [
                        'text' => $after < 0
                            ? __('hrppn.resources.my_leave.balance_insufficient', [
                                'available' => number_format($available, 1),
                                'days' => number_format($days, 1),
                            ])
                            : __('hrppn.resources.my_leave.balance_after_apply', [
                                'available' => number_format($available, 1),
                                'days' => number_format($days, 1),
                                'after' => number_format($after, 1),
                            ]),
                        'color' => $after < 0 ? 'danger' : 'success',
                    ];
                }
            } catch (Throwable) {
                // Fall back to plain available balance text.
            }
        }

        return [
            'text' => __('hrppn.resources.my_leave.balance_option', ['days' => number_format($available, 1)]),
            'color' => $available > 0 ? 'success' : 'danger',
        ];
    }

    protected static function resolveCurrentBranch(): ?Branch
    {
        $branch = app(BranchContext::class)->branch();
        if ($branch instanceof Branch) {
            return $branch;
        }

        $tenant = Filament::getTenant();

        return $tenant instanceof Branch ? $tenant : null;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLeaveApplications::route('/'),
            'create' => CreateLeaveApplication::route('/create'),
        ];
    }
}
