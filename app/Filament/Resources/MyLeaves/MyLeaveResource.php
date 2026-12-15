<?php

declare(strict_types=1);

namespace App\Filament\Resources\MyLeaves;

use App\Enums\HalfDayPeriod;
use App\Enums\LeaveStatus;
use App\Enums\SystemRole;
use App\Filament\Resources\MyLeaves\Pages\CreateMyLeave;
use App\Filament\Resources\MyLeaves\Pages\ListMyLeaves;
use App\Models\Employee;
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
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use LogicException;

class MyLeaveResource extends Resource
{
    protected static ?string $model = LeaveApplication::class;

    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar';

    protected static ?int $navigationSort = 1;

    protected static bool $shouldRegisterNavigation = false;

    public static function getNavigationLabel(): string
    {
        return __('hrppn.nav.apply.leave');
    }

    public static function getModelLabel(): string
    {
        return __('hrppn.resources.my_leave.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('hrppn.resources.my_leave.plural');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('hrppn.nav.groups.apply');
    }

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function canShowInApplyMenu(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();

        if ($user === null || ! static::canViewAny()) {
            return false;
        }

        if (! ($user->isSuperAdmin() || $user->hasRole([SystemRole::HrPpn->value, SystemRole::BranchAdmin->value]))) {
            return true;
        }

        return Employee::query()
            ->withoutGlobalScope('branch')
            ->where('user_id', $user->getKey())
            ->exists();
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    /**
     * @return Builder<LeaveApplication>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var User|null $user */
        $user = Auth::user();
        $userId = $user?->getKey() ?? 0;

        return LeaveApplication::query()
            ->withoutGlobalScope('branch')
            ->with(['leaveType', 'branch'])
            ->whereHas('employee', fn (Builder $query): Builder => $query->where('user_id', $userId));
    }

    public static function resolveActiveEmployment(): ?Employment
    {
        /** @var User|null $user */
        $user = Auth::user();
        if ($user === null) {
            return null;
        }

        return Employment::query()
            ->withoutGlobalScope('branch')
            ->with(['branch', 'employee'])
            ->where('is_archived', false)
            ->whereHas('employee', fn (Builder $query): Builder => $query->where('user_id', $user->getKey()))
            ->first();
    }

    public static function form(Schema $schema): Schema
    {
        $employment = static::resolveActiveEmployment();
        $branchId = $employment instanceof Employment ? $employment->branch_id : app(BranchContext::class)->id();

        return $schema
            ->components([
                Section::make(__('hrppn.resources.my_leave.apply_action'))
                    ->columns(2)
                    ->schema([
                        Select::make('leave_type_id')
                            ->label(__('hrppn.resources.leave_application.fields.leave_type'))
                            ->options(fn (): array => LeaveType::query()
                                ->withoutGlobalScope('branch')
                                ->where('branch_id', $branchId)
                                ->where('is_active', true)
                                ->get()
                                ->mapWithKeys(fn (LeaveType $type): array => [$type->getKey() => $type->localized_name])
                                ->all())
                            ->required()
                            ->live()
                            ->columnSpanFull(),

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
                            ->helperText(function (Get $get) use ($employment): string {
                                if ($employment === null) {
                                    return '';
                                }
                                $start = $get('start_date');
                                $end = $get('end_date');
                                $typeId = $get('leave_type_id');
                                if (! $start || ! $end || ! $typeId) {
                                    return '';
                                }

                                /** @var LeaveType|null $type */
                                $type = LeaveType::query()->withoutGlobalScope('branch')->find((int) $typeId);
                                if ($type === null) {
                                    return '';
                                }

                                $days = app(LeaveDayCalculator::class)->calculateDays(
                                    $employment->branch,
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
                TextColumn::make('leaveType.localized_name')
                    ->label(__('hrppn.resources.leave_application.fields.leave_type')),

                TextColumn::make('start_date')
                    ->label(__('hrppn.resources.leave_application.fields.start_date'))
                    ->date(config('hrppn.formatting.date', 'd/m/Y')),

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

                TextColumn::make('decision_notes')
                    ->label(__('hrppn.resources.leave_application.fields.decision_notes'))
                    ->placeholder('-')
                    ->limit(40),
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

                Action::make('cancel')
                    ->label(__('hrppn.resources.leave_application.actions.cancel'))
                    ->icon('heroicon-o-x-mark')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (LeaveApplication $record): bool => $record->status === LeaveStatus::Pending && Gate::allows('delete', $record))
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
            'index' => ListMyLeaves::route('/'),
            'create' => CreateMyLeave::route('/create'),
        ];
    }
}
