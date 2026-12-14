<?php

declare(strict_types=1);

namespace App\Filament\Resources\LeaveEntitlements;

use App\Enums\EmploymentStatus;
use App\Enums\SystemRole;
use App\Filament\Resources\LeaveEntitlements\Pages\ListLeaveEntitlements;
use App\Models\Employment;
use App\Models\LeaveEntitlement;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\Leave\LeaveEntitlementService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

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
            ->with(['employment.employee', 'leaveType'])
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
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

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
                    ->options([
                        (string) now()->year => (string) now()->year,
                        (string) (now()->year + 1) => (string) (now()->year + 1),
                    ])
                    ->default((string) now()->year),
                SelectFilter::make('leave_type_id')
                    ->label(__('hrppn.resources.leave_entitlement.fields.leave_type'))
                    ->relationship('leaveType', 'name_ms')
                    ->getOptionLabelFromRecordUsing(fn (LeaveType $record): string => $record->localized_name),
            ])
            ->recordActions([
                Action::make('adjust')
                    ->label(__('hrppn.resources.leave_entitlement.actions.adjust'))
                    ->icon('heroicon-o-adjustments-horizontal')
                    ->visible(fn (LeaveEntitlement $record): bool => Gate::allows('adjust', $record))
                    ->schema([
                        TextInput::make('delta_days')
                            ->label(__('hrppn.resources.leave_entitlement.fields.delta_days'))
                            ->numeric()
                            ->step(0.5)
                            ->required(),
                        TextInput::make('reason')
                            ->label(__('hrppn.resources.leave_entitlement.fields.adjust_reason'))
                            ->required()
                            ->maxLength(255),
                    ])
                    ->action(function (LeaveEntitlement $record, array $data): void {
                        /** @var User $actor */
                        $actor = Auth::user();
                        app(LeaveEntitlementService::class)->adjustBalance(
                            entitlement: $record,
                            delta: (float) $data['delta_days'],
                            reason: (string) $data['reason'],
                            actor: $actor,
                        );

                        Notification::make()
                            ->title(__('hrppn.resources.leave_entitlement.actions.adjusted_notice'))
                            ->success()
                            ->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLeaveEntitlements::route('/'),
        ];
    }
}
