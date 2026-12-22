<?php

declare(strict_types=1);

namespace App\Filament\Resources\AttendanceLogs;

use App\Enums\AttendanceStatus;
use App\Enums\SystemRole;
use App\Filament\Resources\AttendanceLogs\Pages\ListAttendanceLogs;
use App\Models\AttendanceLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Employment;
use App\Models\User;
use App\Services\Attendance\ReverseGeocoderService;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AttendanceLogResource extends Resource
{
    protected static ?string $model = AttendanceLog::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-finger-print';

    protected static ?int $navigationSort = 23;

    public static function getModelLabel(): string
    {
        return __('hrppn.resources.attendance_log.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('hrppn.resources.attendance_log.plural');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('hrppn.nav.groups.hr');
    }

    public static function canViewAny(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();

        return parent::canViewAny()
            && $user !== null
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
        return parent::getEloquentQuery()->with(['branch', 'employment.department', 'employee']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query): Builder => $query
                ->orderByDesc('work_date')
                ->orderByDesc('clock_in_at')
                ->orderByDesc('id'))
            ->columns([
                TextColumn::make('work_date')
                    ->label(__('hrppn.resources.attendance_log.fields.work_date'))
                    ->date(config('hrppn.formatting.date', 'd/m/Y'))
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query
                        ->orderBy('work_date', $direction)
                        ->orderBy('clock_in_at', $direction)),

                TextColumn::make('employment.staff_no')
                    ->label(__('hrppn.resources.attendance_log.fields.staff_no'))
                    ->searchable()
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy(
                        Employment::query()
                            ->withoutGlobalScope('branch')
                            ->select('staff_no')
                            ->whereColumn('employments.id', 'attendance_logs.employment_id')
                            ->limit(1),
                        $direction,
                    )),

                TextColumn::make('employee.full_name')
                    ->label(__('hrppn.resources.attendance_log.fields.employee'))
                    ->searchable()
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy(
                        Employee::query()
                            ->withoutGlobalScope('branch')
                            ->select('full_name')
                            ->whereColumn('employees.id', 'attendance_logs.employee_id')
                            ->limit(1),
                        $direction,
                    )),

                TextColumn::make('employment.department.localized_name')
                    ->label(__('hrppn.resources.attendance_log.fields.department'))
                    ->placeholder('-')
                    ->sortable(query: function (Builder $query, string $direction): Builder {
                        $column = app()->getLocale() === 'en' ? 'departments.name_en' : 'departments.name_ms';

                        return $query->orderBy(
                            Employment::query()
                                ->withoutGlobalScope('branch')
                                ->join('departments', 'departments.id', '=', 'employments.department_id')
                                ->select($column)
                                ->whereColumn('employments.id', 'attendance_logs.employment_id')
                                ->limit(1),
                            $direction,
                        );
                    })
                    ->toggleable(),

                TextColumn::make('clock_in_at')
                    ->label(__('hrppn.resources.attendance_log.fields.clock_in'))
                    ->dateTime('H:i')
                    ->placeholder('-')
                    ->sortable(),

                static::locationColumn('clock_in_location', 'hrppn.resources.attendance_log.fields.clock_in_location', 'in'),

                TextColumn::make('clock_out_at')
                    ->label(__('hrppn.resources.attendance_log.fields.clock_out'))
                    ->dateTime('H:i')
                    ->placeholder('-')
                    ->sortable(),

                static::locationColumn('clock_out_location', 'hrppn.resources.attendance_log.fields.clock_out_location', 'out'),

                TextColumn::make('late_minutes')
                    ->label(__('hrppn.resources.attendance_log.fields.late_minutes'))
                    ->numeric()
                    ->alignCenter()
                    ->sortable(),

                TextColumn::make('early_leave_minutes')
                    ->label(__('hrppn.resources.attendance_log.fields.early_leave_minutes'))
                    ->numeric()
                    ->alignCenter()
                    ->sortable(),

                IconColumn::make('is_within_geofence')
                    ->label(__('hrppn.resources.attendance_log.fields.geofence'))
                    ->boolean()
                    ->sortable(),

                TextColumn::make('source')
                    ->label(__('hrppn.resources.attendance_log.fields.source'))
                    ->badge()
                    ->color('gray')
                    ->sortable(),

                TextColumn::make('status')
                    ->label(__('hrppn.resources.attendance_log.fields.status'))
                    ->badge()
                    ->color(fn (AttendanceStatus $state): string => $state->getColor())
                    ->sortable(),
            ])
            ->filters([
                Filter::make('work_date')
                    ->columns(2)
                    ->schema([
                        DatePicker::make('date_from')
                            ->label(__('hrppn.resources.attendance_log.filters.date_from'))
                            ->displayFormat('d/m/Y'),
                        DatePicker::make('date_until')
                            ->label(__('hrppn.resources.attendance_log.filters.date_until'))
                            ->displayFormat('d/m/Y'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                is_string($data['date_from'] ?? null) && $data['date_from'] !== '',
                                fn (Builder $q): Builder => $q->whereDate('work_date', '>=', (string) $data['date_from']),
                            )
                            ->when(
                                is_string($data['date_until'] ?? null) && $data['date_until'] !== '',
                                fn (Builder $q): Builder => $q->whereDate('work_date', '<=', (string) $data['date_until']),
                            );
                    })
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];
                        $dateFormat = (string) config('hrppn.formatting.date', 'd/m/Y');

                        if (is_string($data['date_from'] ?? null) && $data['date_from'] !== '') {
                            $indicators[] = __('hrppn.resources.attendance_log.filters.date_from').': '.CarbonImmutable::parse((string) $data['date_from'])->format($dateFormat);
                        }
                        if (is_string($data['date_until'] ?? null) && $data['date_until'] !== '') {
                            $indicators[] = __('hrppn.resources.attendance_log.filters.date_until').': '.CarbonImmutable::parse((string) $data['date_until'])->format($dateFormat);
                        }

                        return $indicators;
                    }),

                SelectFilter::make('department_id')
                    ->label(__('hrppn.resources.attendance_log.fields.department'))
                    ->options(fn (): array => Department::query()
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

                SelectFilter::make('status')
                    ->label(__('hrppn.resources.attendance_log.fields.status'))
                    ->options(AttendanceStatus::options()),
            ])
            ->recordActions([
                DeleteAction::make()
                    ->modalDescription(__('hrppn.resources.attendance_log.actions.delete_warning'))
                    ->schema(static::passwordConfirmationSchema()),
            ])
            ->toolbarActions([
                DeleteBulkAction::make()
                    ->modalDescription(__('hrppn.resources.attendance_log.actions.delete_warning'))
                    ->schema(static::passwordConfirmationSchema()),
            ]);
    }

    /**
     * @return list<TextInput>
     */
    protected static function passwordConfirmationSchema(): array
    {
        return [
            TextInput::make('current_password')
                ->label(__('hrppn.resources.attendance_log.actions.confirm_password'))
                ->placeholder(__('hrppn.resources.attendance_log.actions.confirm_password_placeholder'))
                ->password()
                ->revealable()
                ->required()
                ->currentPassword(guard: Filament::getAuthGuard())
                ->dehydrated(false),
        ];
    }

    protected static function locationColumn(string $name, string $labelKey, string $direction): TextColumn
    {
        $isClockIn = $direction === 'in';

        return TextColumn::make($name)
            ->label(__($labelKey))
            ->state(fn (AttendanceLog $record): ?string => app(ReverseGeocoderService::class)->resolveForLog($record, $direction))
            ->tooltip(function (AttendanceLog $record) use ($isClockIn): ?string {
                $lat = $isClockIn ? $record->clock_in_lat : $record->clock_out_lat;
                $lng = $isClockIn ? $record->clock_in_lng : $record->clock_out_lng;

                if ($lat === null || $lng === null) {
                    return null;
                }

                return number_format($lat, 5, '.', '').', '.number_format($lng, 5, '.', '');
            })
            ->placeholder('-')
            ->wrap()
            ->searchable()
            ->sortable()
            ->toggleable();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAttendanceLogs::route('/'),
        ];
    }
}
