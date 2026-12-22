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
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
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
        /** @var array<int, Collection<int, LeaveEntitlement>> $entitlementsCache */
        $entitlementsCache = [];
        $loadEntitlements = function (int $year) use ($employment, &$entitlementsCache): Collection {
            return $entitlementsCache[$year] ??= static::getVisibleEntitlements($employment, $year);
        };

        return $schema
            ->components([
                View::make('filament.resources.my-leaves.partials.balance-cards')
                    ->viewData(function (Get $get) use ($loadEntitlements): array {
                        $year = static::resolveLeaveYear($get('start_date'));

                        return [
                            'entitlements' => $loadEntitlements($year),
                            'year' => $year,
                            'compact' => true,
                        ];
                    })
                    ->visible(fn (): bool => $employment !== null)
                    ->columnSpanFull(),

                Section::make(__('hrppn.resources.my_leave.apply_action'))
                    ->columns(2)
                    ->schema([
                        Select::make('leave_type_id')
                            ->label(__('hrppn.resources.leave_application.fields.leave_type'))
                            ->options(function (Get $get) use ($loadEntitlements): array {
                                $year = static::resolveLeaveYear($get('start_date'));

                                return $loadEntitlements($year)
                                    ->mapWithKeys(function (LeaveEntitlement $entitlement): array {
                                        $available = number_format($entitlement->available_days, 1);
                                        $label = $entitlement->leaveType->localized_name.' ('
                                            .__('hrppn.resources.my_leave.balance_option', ['days' => $available]).')';

                                        return [$entitlement->leave_type_id => $label];
                                    })
                                    ->all();
                            })
                            ->default(fn () => $loadEntitlements((int) now()->year)->first()?->leave_type_id)
                            ->required()
                            ->live(),

                        TextEntry::make('available_balance_preview')
                            ->label(__('hrppn.resources.my_leave.available_balance_label'))
                            ->badge()
                            ->color(fn (Get $get): string => static::resolveBalancePreview($employment, $get, $loadEntitlements)['color'])
                            ->state(fn (Get $get): string => static::resolveBalancePreview($employment, $get, $loadEntitlements)['text']),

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

    /**
     * @return Collection<int, LeaveEntitlement>
     */
    public static function getVisibleEntitlements(?Employment $employment, int $year): Collection
    {
        if ($employment === null) {
            return collect();
        }

        return app(LeaveEntitlementService::class)
            ->getVisibleEntitlementsForApplication($employment, $year);
    }

    protected static function resolveLeaveYear(mixed $startDate): int
    {
        if (is_string($startDate) && $startDate !== '') {
            return CarbonImmutable::parse($startDate)->year;
        }

        return (int) now()->year;
    }

    /**
     * @param  (callable(int): Collection<int, LeaveEntitlement>)|null  $loader
     * @return array{text: string, color: string}
     */
    protected static function resolveBalancePreview(?Employment $employment, Get $get, ?callable $loader = null): array
    {
        if ($employment === null) {
            return ['text' => '-', 'color' => 'gray'];
        }

        $typeId = $get('leave_type_id');
        if (! is_numeric($typeId)) {
            return ['text' => '-', 'color' => 'gray'];
        }

        $year = static::resolveLeaveYear($get('start_date'));
        $entitlements = $loader !== null ? $loader($year) : static::getVisibleEntitlements($employment, $year);
        /** @var LeaveEntitlement|null $entitlement */
        $entitlement = $entitlements->firstWhere('leave_type_id', (int) $typeId);

        if ($entitlement === null) {
            return ['text' => '-', 'color' => 'gray'];
        }

        $requestedDays = null;
        $start = $get('start_date');
        $end = $get('end_date');

        if (is_string($start) && $start !== '' && is_string($end) && $end !== '') {
            $startCarbon = CarbonImmutable::parse($start);
            $endCarbon = CarbonImmutable::parse($end);
            if ($endCarbon->gte($startCarbon)) {
                $requestedDays = app(LeaveDayCalculator::class)->calculateDays(
                    $employment->branch,
                    $entitlement->leaveType,
                    $startCarbon,
                    $endCarbon,
                    (bool) $get('is_half_day'),
                );
            }
        }

        return app(LeaveEntitlementService::class)->formatBalancePreview($entitlement, $requestedDays);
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
