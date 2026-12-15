<?php

declare(strict_types=1);

namespace App\Filament\Resources\AttendanceLogs;

use App\Enums\AttendanceStatus;
use App\Enums\SystemRole;
use App\Filament\Resources\AttendanceLogs\Pages\ListAttendanceLogs;
use App\Models\AttendanceLog;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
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
        return parent::getEloquentQuery()->with(['employment', 'employee']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('work_date', 'desc')
            ->columns([
                TextColumn::make('work_date')
                    ->label(__('hrppn.resources.attendance_log.fields.work_date'))
                    ->date(config('hrppn.formatting.date', 'd/m/Y'))
                    ->sortable(),
                TextColumn::make('employment.staff_no')
                    ->label(__('hrppn.resources.attendance_log.fields.staff_no'))
                    ->searchable(),
                TextColumn::make('employee.full_name')
                    ->label(__('hrppn.resources.attendance_log.fields.employee'))
                    ->searchable(),
                TextColumn::make('clock_in_at')
                    ->label(__('hrppn.resources.attendance_log.fields.clock_in'))
                    ->dateTime('H:i')
                    ->placeholder('-'),
                TextColumn::make('clock_out_at')
                    ->label(__('hrppn.resources.attendance_log.fields.clock_out'))
                    ->dateTime('H:i')
                    ->placeholder('-'),
                TextColumn::make('late_minutes')
                    ->label(__('hrppn.resources.attendance_log.fields.late_minutes'))
                    ->numeric()
                    ->alignCenter(),
                TextColumn::make('early_leave_minutes')
                    ->label(__('hrppn.resources.attendance_log.fields.early_leave_minutes'))
                    ->numeric()
                    ->alignCenter(),
                IconColumn::make('is_within_geofence')
                    ->label(__('hrppn.resources.attendance_log.fields.geofence'))
                    ->boolean(),
                TextColumn::make('source')
                    ->label(__('hrppn.resources.attendance_log.fields.source'))
                    ->badge()
                    ->color('gray'),
                TextColumn::make('status')
                    ->label(__('hrppn.resources.attendance_log.fields.status'))
                    ->badge()
                    ->color(fn (AttendanceStatus $state): string => $state->getColor()),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('hrppn.resources.attendance_log.fields.status'))
                    ->options(AttendanceStatus::options()),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAttendanceLogs::route('/'),
        ];
    }
}
