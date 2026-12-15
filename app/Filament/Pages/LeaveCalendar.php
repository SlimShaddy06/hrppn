<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\LeaveStatus;
use App\Enums\SystemRole;
use App\Models\Branch;
use App\Models\LeaveApplication;
use App\Models\PublicHoliday;
use App\Models\User;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;

class LeaveCalendar extends Page
{
    protected string $view = 'filament.pages.leave-calendar';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?int $navigationSort = 15;

    public int $monthOffset = 0;

    public static function getNavigationLabel(): string
    {
        return __('hrppn.leave_calendar.nav_label');
    }

    public function getTitle(): string|Htmlable
    {
        return __('hrppn.leave_calendar.title');
    }

    public static function getNavigationGroup(): ?string
    {
        /** @var User|null $user */
        $user = Auth::user();

        if ($user !== null && ($user->isSuperAdmin() || $user->hasRole([SystemRole::HrPpn->value, SystemRole::BranchAdmin->value]))) {
            return __('hrppn.nav.groups.leave');
        }

        return __('hrppn.nav.groups.hr');
    }

    public static function getNavigationSort(): ?int
    {
        /** @var User|null $user */
        $user = Auth::user();

        if ($user !== null && ($user->isSuperAdmin() || $user->hasRole([SystemRole::HrPpn->value, SystemRole::BranchAdmin->value]))) {
            return 15;
        }

        return 9;
    }

    public function previousMonth(): void
    {
        $this->monthOffset--;
    }

    public function nextMonth(): void
    {
        $this->monthOffset++;
    }

    public function currentMonth(): void
    {
        $this->monthOffset = 0;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        /** @var Branch|null $tenant */
        $tenant = Filament::getTenant();
        $weekendDays = $tenant instanceof Branch
            ? array_map(static fn (string $d): string => strtolower($d), $tenant->weekend_days)
            : ['friday', 'saturday'];

        $now = CarbonImmutable::now('Asia/Kuala_Lumpur');
        $monthStart = $now->startOfMonth()->addMonths($this->monthOffset);
        $monthEnd = $monthStart->endOfMonth();

        /** @var array<string, list<string>> $holidaysByDate */
        $holidaysByDate = [];
        $holidays = PublicHoliday::query()
            ->forBranch($tenant?->getKey())
            ->where('is_active', true)
            ->whereBetween('date', [$monthStart->toDateString(), $monthEnd->toDateString()])
            ->get();

        foreach ($holidays as $holiday) {
            $holidaysByDate[$holiday->date->toDateString()][] = $holiday->localized_name;
        }

        $leaves = LeaveApplication::query()
            ->with(['employee', 'leaveType'])
            ->where('status', LeaveStatus::Approved->value)
            ->whereDate('start_date', '<=', $monthEnd->toDateString())
            ->whereDate('end_date', '>=', $monthStart->toDateString())
            ->orderBy('start_date')
            ->get();

        /** @var array<string, list<string>> $leavesByDate */
        $leavesByDate = [];
        foreach ($leaves as $leave) {
            $from = $leave->start_date->gt($monthStart) ? CarbonImmutable::instance($leave->start_date) : $monthStart;
            $to = $leave->end_date->lt($monthEnd) ? CarbonImmutable::instance($leave->end_date) : $monthEnd;

            for ($cursor = $from; $cursor->lte($to); $cursor = $cursor->addDay()) {
                $leavesByDate[$cursor->toDateString()][] = $leave->employee->full_name.' ('.$leave->leaveType->code.')';
            }
        }

        $calendarWeeks = [];
        $gridStart = $monthStart->startOfWeek(CarbonImmutable::SUNDAY);
        $gridEnd = $monthEnd->endOfWeek(CarbonImmutable::SATURDAY);
        $cursor = $gridStart;

        while ($cursor->lte($gridEnd)) {
            $week = [];
            for ($i = 0; $i < 7; $i++) {
                $dateKey = $cursor->toDateString();
                $daySlug = strtolower($cursor->englishDayOfWeek);
                $week[] = [
                    'date' => $cursor,
                    'inMonth' => $cursor->month === $monthStart->month,
                    'isToday' => $dateKey === $now->toDateString(),
                    'isRestDay' => in_array($daySlug, $weekendDays, true),
                    'holidays' => $holidaysByDate[$dateKey] ?? [],
                    'leaves' => $leavesByDate[$dateKey] ?? [],
                ];
                $cursor = $cursor->addDay();
            }
            $calendarWeeks[] = $week;
        }

        return [
            'monthLabel' => $monthStart->locale(app()->getLocale())->translatedFormat('F Y'),
            'calendarWeeks' => $calendarWeeks,
            'leaves' => $leaves,
        ];
    }
}
