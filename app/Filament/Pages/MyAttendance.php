<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Models\AttendanceLog;
use App\Models\Employee;
use App\Models\Employment;
use App\Models\User;
use App\Services\Attendance\AttendanceService;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use LogicException;

class MyAttendance extends Page
{
    protected string $view = 'filament.pages.my-attendance';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-map-pin';

    protected static ?int $navigationSort = 3;

    public ?float $latitude = null;

    public ?float $longitude = null;

    public ?string $locationName = null;

    public static function getNavigationLabel(): string
    {
        return __('hrppn.my_attendance.nav_label');
    }

    public function getTitle(): string|Htmlable
    {
        return __('hrppn.my_attendance.title');
    }

    public static function getNavigationGroup(): ?string
    {
        return User::personalNavigationGroup('hrppn.nav.groups.hr');
    }

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();
        if ($user === null) {
            return false;
        }

        return Employee::query()
            ->withoutGlobalScope('branch')
            ->where('user_id', $user->getKey())
            ->exists();
    }

    public function clockIn(): void
    {
        $employment = $this->resolveActiveEmployment();
        if ($employment === null) {
            return;
        }

        try {
            app(AttendanceService::class)->clockIn(
                employment: $employment,
                timestamp: CarbonImmutable::now('Asia/Kuala_Lumpur'),
                lat: $this->latitude,
                lng: $this->longitude,
                locationName: $this->locationName,
            );

            $this->locationName = null;

            Notification::make()
                ->title(__('hrppn.my_attendance.clocked_in_notice'))
                ->success()
                ->send();
        } catch (LogicException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public function clockOut(): void
    {
        $employment = $this->resolveActiveEmployment();
        if ($employment === null) {
            return;
        }

        try {
            app(AttendanceService::class)->clockOut(
                employment: $employment,
                timestamp: CarbonImmutable::now('Asia/Kuala_Lumpur'),
                lat: $this->latitude,
                lng: $this->longitude,
                locationName: $this->locationName,
            );

            $this->locationName = null;

            Notification::make()
                ->title(__('hrppn.my_attendance.clocked_out_notice'))
                ->success()
                ->send();
        } catch (LogicException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $employment = $this->resolveActiveEmployment();
        $today = CarbonImmutable::now('Asia/Kuala_Lumpur')->toDateString();

        $todayLog = $employment !== null
            ? AttendanceLog::query()
                ->withoutGlobalScope('branch')
                ->with('branch')
                ->where('employment_id', $employment->getKey())
                ->whereDate('work_date', $today)
                ->first()
            : null;

        $recentLogs = $employment !== null
            ? AttendanceLog::query()
                ->withoutGlobalScope('branch')
                ->with('branch')
                ->where('employment_id', $employment->getKey())
                ->orderByDesc('work_date')
                ->limit(15)
                ->get()
            : collect();

        return [
            'employment' => $employment,
            'todayLog' => $todayLog,
            'recentLogs' => $recentLogs,
        ];
    }

    protected function resolveActiveEmployment(): ?Employment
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
}
