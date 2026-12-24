<?php

declare(strict_types=1);

namespace App\Filament\Resources\AttendanceLogs;

use App\Enums\AttendanceNoteCategory;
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
use Filament\Support\Enums\TextSize;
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
        $compactHeader = ['class' => 'px-2.5 py-2 text-xs'];
        $compactCell = ['class' => 'px-2.5 py-2 text-xs align-top'];

        return $table
            ->defaultSort(fn (Builder $query): Builder => $query
                ->orderByDesc('work_date')
                ->orderByDesc('clock_in_at')
                ->orderByDesc('id'))
            ->columns([
                TextColumn::make('work_date')
                    ->label(__('hrppn.resources.attendance_log.fields.work_date'))
                    ->date(config('hrppn.formatting.date', 'd/m/Y'))
                    ->size(TextSize::ExtraSmall)
                    ->extraHeaderAttributes($compactHeader)
                    ->extraCellAttributes($compactCell)
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query
                        ->orderBy('work_date', $direction)
                        ->orderBy('clock_in_at', $direction)),

                TextColumn::make('employee.full_name')
                    ->label(__('hrppn.resources.attendance_log.fields.employee'))
                    ->size(TextSize::ExtraSmall)
                    ->weight('semibold')
                    ->description(fn (AttendanceLog $record): string => $record->employment->staff_no)
                    ->wrap()
                    ->extraHeaderAttributes($compactHeader)
                    ->extraCellAttributes($compactCell)
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->where(function (Builder $q) use ($search): void {
                            $q->whereHas('employee', fn (Builder $empQ): Builder => $empQ->where('full_name', 'like', "%{$search}%"))
                                ->orWhereHas('employment', fn (Builder $empQ): Builder => $empQ->where('staff_no', 'like', "%{$search}%"));
                        });
                    })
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
                    ->size(TextSize::ExtraSmall)
                    ->placeholder('-')
                    ->wrap()
                    ->extraHeaderAttributes($compactHeader)
                    ->extraCellAttributes($compactCell)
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
                    }),

                static::timeAndLocationColumn(
                    name: 'clock_in_at',
                    labelKey: 'hrppn.resources.attendance_log.fields.clock_in_and_location',
                    locationColumn: 'clock_in_location',
                    direction: 'in',
                    compactHeader: $compactHeader,
                    compactCell: $compactCell,
                ),

                static::timeAndLocationColumn(
                    name: 'clock_out_at',
                    labelKey: 'hrppn.resources.attendance_log.fields.clock_out_and_location',
                    locationColumn: 'clock_out_location',
                    direction: 'out',
                    compactHeader: $compactHeader,
                    compactCell: $compactCell,
                ),

                TextColumn::make('late_minutes')
                    ->label(__('hrppn.resources.attendance_log.fields.late_short'))
                    ->size(TextSize::ExtraSmall)
                    ->formatStateUsing(fn (int $state): string => $state > 0 ? "{$state}m" : '-')
                    ->alignCenter()
                    ->extraHeaderAttributes($compactHeader)
                    ->extraCellAttributes($compactCell)
                    ->sortable(),

                TextColumn::make('status')
                    ->label(__('hrppn.resources.attendance_log.fields.status'))
                    ->badge()
                    ->size(TextSize::ExtraSmall)
                    ->color(fn (AttendanceStatus $state): string => $state->getColor())
                    ->description(function (AttendanceLog $record): ?string {
                        $notes = [];
                        if ($record->early_leave_minutes > 0) {
                            $notes[] = __('hrppn.resources.attendance_log.fields.early_short', ['min' => $record->early_leave_minutes]);
                        }
                        if (! $record->is_within_geofence) {
                            $notes[] = __('hrppn.resources.attendance_log.fields.outside_geofence');
                        }

                        return $notes !== [] ? implode(' • ', $notes) : null;
                    })
                    ->extraHeaderAttributes($compactHeader)
                    ->extraCellAttributes($compactCell)
                    ->sortable(),

                TextColumn::make('early_leave_minutes')
                    ->label(__('hrppn.resources.attendance_log.fields.early_leave_minutes'))
                    ->size(TextSize::ExtraSmall)
                    ->numeric()
                    ->alignCenter()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('notes')
                    ->label(__('hrppn.my_attendance.remarks_column'))
                    ->size(TextSize::ExtraSmall)
                    ->state(function (AttendanceLog $record): string {
                        $parts = [];
                        if ($record->note_category !== null) {
                            $parts[] = $record->note_category->getLabel();
                        }
                        if ($record->destination !== null && $record->destination !== '') {
                            $parts[] = '→ '.$record->destination;
                        }
                        if ($record->notes !== null && $record->notes !== '') {
                            $parts[] = $record->notes;
                        }

                        return $parts !== [] ? implode(' | ', $parts) : '-';
                    })
                    ->wrap()
                    ->searchable(['destination', 'notes'])
                    ->extraHeaderAttributes($compactHeader)
                    ->extraCellAttributes($compactCell),

                IconColumn::make('is_within_geofence')
                    ->label(__('hrppn.resources.attendance_log.fields.geofence'))
                    ->boolean()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('source')
                    ->label(__('hrppn.resources.attendance_log.fields.source'))
                    ->size(TextSize::ExtraSmall)
                    ->badge()
                    ->color('gray')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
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

                SelectFilter::make('note_category')
                    ->label(__('hrppn.my_attendance.note_category'))
                    ->options(AttendanceNoteCategory::options()),
            ])
            ->recordActions([
                DeleteAction::make()
                    ->iconButton()
                    ->tooltip(__('filament-actions::delete.single.label'))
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
    public static function passwordConfirmationSchema(): array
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

    /**
     * @param  array<string, string>  $compactHeader
     * @param  array<string, string>  $compactCell
     */
    protected static function timeAndLocationColumn(
        string $name,
        string $labelKey,
        string $locationColumn,
        string $direction,
        array $compactHeader,
        array $compactCell,
    ): TextColumn {
        $isClockIn = $direction === 'in';

        return TextColumn::make($name)
            ->label(__($labelKey))
            ->dateTime('H:i')
            ->size(TextSize::ExtraSmall)
            ->weight('semibold')
            ->placeholder('-')
            ->description(fn (AttendanceLog $record): ?string => app(ReverseGeocoderService::class)->resolveForLog($record, $direction))
            ->tooltip(function (AttendanceLog $record) use ($isClockIn): ?string {
                $lat = $isClockIn ? $record->clock_in_lat : $record->clock_out_lat;
                $lng = $isClockIn ? $record->clock_in_lng : $record->clock_out_lng;

                if ($lat === null || $lng === null) {
                    return null;
                }

                return number_format($lat, 5, '.', '').', '.number_format($lng, 5, '.', '');
            })
            ->wrap()
            ->extraHeaderAttributes($compactHeader)
            ->extraCellAttributes($compactCell)
            ->searchable([$locationColumn])
            ->sortable();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAttendanceLogs::route('/'),
        ];
    }
}
