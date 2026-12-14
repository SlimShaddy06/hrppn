<?php

declare(strict_types=1);

namespace App\Filament\Resources\LeaveApplications;

use App\Enums\EmploymentStatus;
use App\Enums\HalfDayPeriod;
use App\Enums\LeaveStatus;
use App\Enums\SystemRole;
use App\Filament\Resources\LeaveApplications\Pages\CreateLeaveApplication;
use App\Filament\Resources\LeaveApplications\Pages\ListLeaveApplications;
use App\Models\Employment;
use App\Models\LeaveApplication;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\Leave\LeaveApplicationService;
use App\Services\Leave\LeaveDayCalculator;
use App\Support\BranchContext;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use LogicException;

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
        return parent::getEloquentQuery()->with(['employment', 'employee', 'leaveType', 'reviewer']);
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
                                    ->with('employee')
                                    ->where('is_archived', false)
                                    ->where('status', EmploymentStatus::Active->value),
                            )
                            ->getOptionLabelFromRecordUsing(fn (Employment $record): string => "{$record->staff_no} — {$record->employee->full_name}")
                            ->required()
                            ->searchable()
                            ->preload(),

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
                            ->preload(),

                        DatePicker::make('start_date')
                            ->label(__('hrppn.resources.leave_application.fields.start_date'))
                            ->required()
                            ->live(),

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
                                $branch = app(BranchContext::class)->branch();
                                $start = $get('start_date');
                                $end = $get('end_date');
                                $typeId = $get('leave_type_id');
                                if ($branch === null || ! $start || ! $end || ! $typeId) {
                                    return '';
                                }

                                /** @var LeaveType|null $type */
                                $type = LeaveType::query()->find((int) $typeId);
                                if ($type === null) {
                                    return '';
                                }

                                $days = app(LeaveDayCalculator::class)->calculateDays(
                                    $branch,
                                    $type,
                                    CarbonImmutable::parse((string) $start),
                                    CarbonImmutable::parse((string) $end),
                                    (bool) $get('is_half_day'),
                                );

                                return __('hrppn.resources.leave_application.fields.days_count').': '.number_format($days, 1);
                            })
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('applied_at', 'desc')
            ->columns([
                TextColumn::make('employment.staff_no')
                    ->label(__('hrppn.resources.leave_application.fields.staff_no'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('employee.full_name')
                    ->label(__('hrppn.resources.leave_application.fields.employee'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('leaveType.localized_name')
                    ->label(__('hrppn.resources.leave_application.fields.leave_type')),

                TextColumn::make('start_date')
                    ->label(__('hrppn.resources.leave_application.fields.start_date'))
                    ->date(config('hrppn.formatting.date', 'd/m/Y'))
                    ->sortable(),

                TextColumn::make('end_date')
                    ->label(__('hrppn.resources.leave_application.fields.end_date'))
                    ->date(config('hrppn.formatting.date', 'd/m/Y')),

                TextColumn::make('days_count')
                    ->label(__('hrppn.resources.leave_application.fields.days_count'))
                    ->numeric(1)
                    ->badge()
                    ->color('primary'),

                TextColumn::make('status')
                    ->label(__('hrppn.resources.leave_application.fields.status'))
                    ->badge()
                    ->color(fn (LeaveStatus $state): string => $state->getColor()),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('hrppn.resources.leave_application.fields.status'))
                    ->options(LeaveStatus::options()),
            ])
            ->recordActions([
                Action::make('download_document')
                    ->label(__('hrppn.resources.leave_application.actions.download_document'))
                    ->icon('heroicon-o-paper-clip')
                    ->color('gray')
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
                    ->visible(fn (LeaveApplication $record): bool => Gate::allows('approve', $record))
                    ->schema([
                        Textarea::make('decision_notes')
                            ->label(__('hrppn.resources.leave_application.fields.decision_notes'))
                            ->rows(2),
                    ])
                    ->action(function (LeaveApplication $record, array $data): void {
                        /** @var User $actor */
                        $actor = Auth::user();
                        app(LeaveApplicationService::class)->approve(
                            application: $record,
                            reviewer: $actor,
                            notes: isset($data['decision_notes']) ? (string) $data['decision_notes'] : null,
                        );

                        Notification::make()
                            ->title(__('hrppn.resources.leave_application.actions.approved_notice'))
                            ->success()
                            ->send();
                    }),

                Action::make('reject')
                    ->label(__('hrppn.resources.leave_application.actions.reject'))
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (LeaveApplication $record): bool => Gate::allows('approve', $record))
                    ->schema([
                        Textarea::make('decision_notes')
                            ->label(__('hrppn.resources.leave_application.fields.decision_notes'))
                            ->required()
                            ->rows(2),
                    ])
                    ->action(function (LeaveApplication $record, array $data): void {
                        /** @var User $actor */
                        $actor = Auth::user();
                        app(LeaveApplicationService::class)->reject(
                            application: $record,
                            reviewer: $actor,
                            notes: (string) $data['decision_notes'],
                        );

                        Notification::make()
                            ->title(__('hrppn.resources.leave_application.actions.rejected_notice'))
                            ->warning()
                            ->send();
                    }),

                Action::make('cancel')
                    ->label(__('hrppn.resources.leave_application.actions.cancel'))
                    ->icon('heroicon-o-no-symbol')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->visible(fn (LeaveApplication $record): bool => in_array($record->status, [LeaveStatus::Pending, LeaveStatus::Approved], true)
                        && Gate::allows('delete', $record))
                    ->action(function (LeaveApplication $record): void {
                        try {
                            /** @var User $actor */
                            $actor = Auth::user();
                            app(LeaveApplicationService::class)->cancel($record, $actor);

                            Notification::make()
                                ->title(__('hrppn.resources.leave_application.actions.cancelled_notice'))
                                ->success()
                                ->send();
                        } catch (LogicException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLeaveApplications::route('/'),
            'create' => CreateLeaveApplication::route('/create'),
        ];
    }
}
