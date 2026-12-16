<?php

declare(strict_types=1);

namespace App\Filament\Resources\MyOvertimes;

use App\Enums\OvertimeDayType;
use App\Enums\OvertimeStatus;
use App\Enums\SystemRole;
use App\Filament\Resources\MyOvertimes\Pages\CreateMyOvertime;
use App\Filament\Resources\MyOvertimes\Pages\ListMyOvertimes;
use App\Filament\Resources\OvertimeRequests\OvertimeRequestResource;
use App\Models\Employee;
use App\Models\Employment;
use App\Models\OvertimeRequest;
use App\Models\User;
use App\Services\Payroll\OvertimeCalculator;
use App\Support\BranchContext;
use App\Support\MoneyHelper;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class MyOvertimeResource extends Resource
{
    protected static ?string $model = OvertimeRequest::class;

    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clock';

    protected static ?int $navigationSort = 1;

    public static function getModelLabel(): string
    {
        return __('hrppn.resources.my_overtime.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('hrppn.resources.my_overtime.plural');
    }

    public static function getNavigationGroup(): ?string
    {
        return User::personalNavigationGroup('hrppn.nav.groups.payroll');
    }

    public static function getNavigationSort(): ?int
    {
        return User::personalNavigationSort(1, 4);
    }

    public static function shouldRegisterNavigation(): bool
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
     * @return Builder<OvertimeRequest>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var User|null $user */
        $user = Auth::user();
        $userId = $user?->getKey() ?? 0;

        return OvertimeRequest::query()
            ->withoutGlobalScope('branch')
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
        return $schema
            ->components([
                Section::make(__('hrppn.resources.my_overtime.label'))
                    ->columns(2)
                    ->schema([
                        DatePicker::make('work_date')
                            ->label(__('hrppn.resources.overtime_request.fields.work_date'))
                            ->required()
                            ->default(now()->toDateString())
                            ->live()
                            ->afterStateUpdated(function (?string $state, Set $set): void {
                                if ($state === null || $state === '') {
                                    return;
                                }
                                $employment = static::resolveActiveEmployment();
                                $branch = $employment->branch ?? app(BranchContext::class)->branch();
                                if ($branch === null) {
                                    return;
                                }
                                $detected = app(OvertimeCalculator::class)->detectDayType($branch, CarbonImmutable::parse($state));
                                $set('day_type', $detected->value);
                            }),

                        Select::make('day_type')
                            ->label(__('hrppn.resources.overtime_request.fields.day_type'))
                            ->options(OvertimeDayType::options())
                            ->default(OvertimeDayType::Normal->value)
                            ->required()
                            ->live(),

                        TextInput::make('hours')
                            ->label(__('hrppn.resources.overtime_request.fields.hours'))
                            ->numeric()
                            ->minValue(0.5)
                            ->maxValue(24)
                            ->step(0.5)
                            ->required()
                            ->live()
                            ->helperText(function (Get $get): string {
                                $employment = static::resolveActiveEmployment();
                                $dayType = OvertimeDayType::tryFrom((string) $get('day_type'));
                                $hours = (float) ($get('hours') ?? 0);
                                if ($employment === null || $dayType === null || $hours <= 0) {
                                    return '';
                                }
                                $estimate = app(OvertimeCalculator::class)->calculate($employment, $dayType, $hours);

                                return __('hrppn.resources.overtime_request.fields.estimated_pay').': '.MoneyHelper::formatCents($estimate['amount_sen']);
                            }),

                        Textarea::make('reason')
                            ->label(__('hrppn.resources.overtime_request.fields.reason'))
                            ->required()
                            ->rows(2)
                            ->columnSpanFull(),

                        OvertimeRequestResource::attachmentUploadField(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('work_date', 'desc')
            ->columns([
                TextColumn::make('work_date')
                    ->label(__('hrppn.resources.overtime_request.fields.work_date'))
                    ->date(config('hrppn.formatting.date', 'd/m/Y'))
                    ->sortable(),

                TextColumn::make('day_type')
                    ->label(__('hrppn.resources.overtime_request.fields.day_type'))
                    ->badge()
                    ->color(fn (OvertimeDayType $state): string => $state->getColor()),

                TextColumn::make('hours')
                    ->label(__('hrppn.resources.overtime_request.fields.hours'))
                    ->numeric(2),

                TextColumn::make('calculated_amount_sen')
                    ->label(__('hrppn.resources.overtime_request.fields.amount'))
                    ->formatStateUsing(fn (int $state): string => MoneyHelper::formatCents($state))
                    ->badge()
                    ->color('primary'),

                TextColumn::make('status')
                    ->label(__('hrppn.resources.overtime_request.fields.status'))
                    ->badge()
                    ->color(fn (OvertimeStatus $state): string => $state->getColor()),

                OvertimeRequestResource::attachmentColumn(),

                TextColumn::make('decision_notes')
                    ->label(__('hrppn.resources.overtime_request.fields.decision_notes'))
                    ->placeholder('-'),
            ])
            ->recordActions([
                Action::make('cancel')
                    ->label(__('hrppn.resources.leave_application.actions.cancel'))
                    ->icon('heroicon-o-no-symbol')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->visible(fn (OvertimeRequest $record): bool => $record->status === OvertimeStatus::Pending)
                    ->action(function (OvertimeRequest $record): void {
                        $record->update(['status' => OvertimeStatus::Cancelled]);

                        Notification::make()
                            ->title(__('hrppn.resources.my_overtime.cancelled_notice'))
                            ->success()
                            ->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMyOvertimes::route('/'),
            'create' => CreateMyOvertime::route('/create'),
        ];
    }
}
