<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\AttendanceNoteCategory;
use App\Enums\AttendanceStatus;
use App\Enums\LeaveStatus;
use App\Models\AttendanceLog;
use App\Models\Employment;
use App\Models\LeaveApplication;
use App\Models\PublicHoliday;
use App\Models\User;
use App\Services\Attendance\AttendanceService;
use App\Services\Attendance\ReverseGeocoderService;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use LogicException;

class MyAttendance extends Page
{
    protected string $view = 'filament.pages.my-attendance';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-map-pin';

    protected static ?int $navigationSort = 3;

    public ?float $latitude = null;

    public ?float $longitude = null;

    public ?string $locationName = null;

    #[Url(as: 'month')]
    public int $selectedMonth = 0;

    #[Url(as: 'year')]
    public int $selectedYear = 0;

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

        return $user instanceof User && $user->hasLinkedEmployee();
    }

    public function mount(): void
    {
        $now = CarbonImmutable::now('Asia/Kuala_Lumpur');
        if ($this->selectedMonth < 1 || $this->selectedMonth > 12) {
            $this->selectedMonth = $now->month;
        }
        if ($this->selectedYear < 2020 || $this->selectedYear > 2050) {
            $this->selectedYear = $now->year;
        }
    }

    public function previousMonth(): void
    {
        $date = $this->resolveSelectedMonthDate()->subMonth();
        $this->selectedYear = $date->year;
        $this->selectedMonth = $date->month;
    }

    public function nextMonth(): void
    {
        $date = $this->resolveSelectedMonthDate()->addMonth();
        $this->selectedYear = $date->year;
        $this->selectedMonth = $date->month;
    }

    public function goCurrentMonth(): void
    {
        $now = CarbonImmutable::now('Asia/Kuala_Lumpur');
        $this->selectedYear = $now->year;
        $this->selectedMonth = $now->month;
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

    public function editNoteAction(): Action
    {
        return Action::make('editNote')
            ->label(__('hrppn.my_attendance.edit_note_btn'))
            ->modalHeading(__('hrppn.my_attendance.edit_note_modal_heading'))
            ->modalSubmitActionLabel(__('hrppn.my_attendance.save_note_btn'))
            ->fillForm(function (array $arguments): array {
                $employment = $this->resolveActiveEmployment();
                $logId = (int) ($arguments['logId'] ?? 0);
                $workDateArg = isset($arguments['workDate']) ? (string) $arguments['workDate'] : null;

                if ($employment !== null && $logId > 0) {
                    /** @var AttendanceLog|null $log */
                    $log = AttendanceLog::query()
                        ->withoutGlobalScope('branch')
                        ->where('employment_id', $employment->getKey())
                        ->whereKey($logId)
                        ->first();

                    if ($log !== null) {
                        return [
                            'work_date' => $log->work_date->toDateString(),
                            'note_category' => $log->note_category?->value,
                            'destination' => $log->destination,
                            'notes' => $log->notes,
                        ];
                    }
                }

                $targetDate = $workDateArg !== null && $workDateArg !== ''
                    ? $workDateArg
                    : CarbonImmutable::now('Asia/Kuala_Lumpur')->toDateString();

                if ($employment !== null) {
                    /** @var AttendanceLog|null $existing */
                    $existing = AttendanceLog::query()
                        ->withoutGlobalScope('branch')
                        ->where('employment_id', $employment->getKey())
                        ->whereDate('work_date', $targetDate)
                        ->first();

                    if ($existing !== null) {
                        return [
                            'work_date' => $existing->work_date->toDateString(),
                            'note_category' => $existing->note_category?->value,
                            'destination' => $existing->destination,
                            'notes' => $existing->notes,
                        ];
                    }
                }

                return [
                    'work_date' => $targetDate,
                    'note_category' => null,
                    'destination' => null,
                    'notes' => null,
                ];
            })
            ->schema([
                DatePicker::make('work_date')
                    ->label(__('hrppn.resources.attendance_log.fields.work_date'))
                    ->displayFormat('d/m/Y')
                    ->maxDate(CarbonImmutable::now('Asia/Kuala_Lumpur')->addDays(14)->toDateString())
                    ->required(),
                Select::make('note_category')
                    ->label(__('hrppn.my_attendance.note_category'))
                    ->options(AttendanceNoteCategory::options())
                    ->placeholder(__('hrppn.my_attendance.note_category_placeholder')),
                TextInput::make('destination')
                    ->label(__('hrppn.my_attendance.destination'))
                    ->placeholder(__('hrppn.my_attendance.destination_placeholder'))
                    ->maxLength(180),
                Textarea::make('notes')
                    ->label(__('hrppn.my_attendance.notes_label'))
                    ->placeholder(__('hrppn.my_attendance.notes_placeholder'))
                    ->rows(3)
                    ->maxLength(1000),
            ])
            ->action(function (array $data): void {
                $employment = $this->resolveActiveEmployment();
                if ($employment === null) {
                    return;
                }

                try {
                    $log = app(AttendanceService::class)->saveNote(
                        employment: $employment,
                        date: CarbonImmutable::parse((string) $data['work_date'], 'Asia/Kuala_Lumpur'),
                        noteCategory: AttendanceNoteCategory::tryFrom((string) ($data['note_category'] ?? '')),
                        destination: isset($data['destination']) ? (string) $data['destination'] : null,
                        notes: isset($data['notes']) ? (string) $data['notes'] : null,
                    );

                    $this->selectedYear = (int) $log->work_date->year;
                    $this->selectedMonth = (int) $log->work_date->month;

                    Notification::make()
                        ->title(__('hrppn.my_attendance.note_saved_notice'))
                        ->success()
                        ->send();
                } catch (LogicException $e) {
                    Notification::make()->title($e->getMessage())->warning()->send();
                }
            });
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $employment = $this->resolveActiveEmployment();
        $now = CarbonImmutable::now('Asia/Kuala_Lumpur');
        $today = $now->toDateString();

        $monthStart = $this->resolveSelectedMonthDate()->startOfMonth();
        $monthEnd = $monthStart->endOfMonth();
        $locale = app()->getLocale();
        $monthLabel = $monthStart->locale($locale)->translatedFormat('F Y');
        $isCurrentMonth = $monthStart->year === $now->year && $monthStart->month === $now->month;

        $todayLog = $employment !== null
            ? AttendanceLog::query()
                ->withoutGlobalScope('branch')
                ->with('branch')
                ->where('employment_id', $employment->getKey())
                ->whereDate('work_date', $today)
                ->first()
            : null;

        $monthlyRows = [];
        $summary = [
            'present' => 0,
            'late' => 0,
            'incomplete' => 0,
            'missing' => 0,
            'notes' => 0,
            'total_hours' => 0.0,
        ];

        if ($employment !== null) {
            $logsByDate = AttendanceLog::query()
                ->withoutGlobalScope('branch')
                ->with('branch')
                ->where('employment_id', $employment->getKey())
                ->whereBetween('work_date', [$monthStart->toDateString(), $monthEnd->toDateString()])
                ->get()
                ->keyBy(fn (AttendanceLog $log): string => $log->work_date->toDateString());

            $holidaysByDate = PublicHoliday::query()
                ->forBranch($employment->branch_id)
                ->where('is_active', true)
                ->whereBetween('date', [$monthStart->toDateString(), $monthEnd->toDateString()])
                ->get()
                ->keyBy(fn (PublicHoliday $holiday): string => $holiday->date->toDateString());

            $approvedLeaves = LeaveApplication::query()
                ->withoutGlobalScope('branch')
                ->with('leaveType:id,code,name_ms,name_en')
                ->where('employment_id', $employment->getKey())
                ->where('status', LeaveStatus::Approved->value)
                ->whereDate('start_date', '<=', $monthEnd->toDateString())
                ->whereDate('end_date', '>=', $monthStart->toDateString())
                ->get();

            $weekendDays = array_map(
                static fn (string $day): string => strtolower($day),
                $employment->branch->weekend_days ?? ['friday', 'saturday'],
            );

            $geocoder = app(ReverseGeocoderService::class);
            $todayDate = $now->startOfDay();

            for ($day = $monthStart; $day->lte($monthEnd); $day = $day->addDay()) {
                $dateStr = $day->toDateString();
                $isWeekend = in_array(strtolower($day->englishDayOfWeek), $weekendDays, true);
                /** @var PublicHoliday|null $holiday */
                $holiday = $holidaysByDate->get($dateStr);
                /** @var AttendanceLog|null $log */
                $log = $logsByDate->get($dateStr);
                /** @var LeaveApplication|null $leave */
                $leave = $approvedLeaves->first(fn (LeaveApplication $app): bool => $app->start_date->toDateString() <= $dateStr && $app->end_date->toDateString() >= $dateStr);

                $isToday = $dateStr === $today;
                $isFuture = $day->gt($todayDate);

                $hasIn = $log !== null && $log->clock_in_at !== null;
                $hasOut = $log !== null && $log->clock_out_at !== null;
                $hasNote = $log !== null && ($log->note_category !== null || filled($log->destination) || filled($log->notes));

                $hoursWorked = null;
                if ($hasIn && $hasOut) {
                    $minutes = max(0, $log->clock_in_at->diffInMinutes($log->clock_out_at));
                    $hoursWorked = round($minutes / 60, 2);
                    $summary['total_hours'] += $hoursWorked;
                }

                if ($hasNote) {
                    $summary['notes']++;
                }

                // Resolve row visual type & status label
                $rowType = 'normal';
                $statusLabel = '-';
                $statusColor = 'gray';
                $statusSub = null;

                if ($holiday !== null && ! $hasIn) {
                    $rowType = 'holiday';
                    $statusLabel = __('hrppn.my_attendance.types.holiday');
                    $statusColor = 'success';
                } elseif ($leave !== null && ! $hasIn) {
                    $rowType = 'leave';
                    $statusLabel = __('hrppn.my_attendance.types.leave');
                    $statusColor = 'info';
                    $statusSub = $leave->leaveType->localized_name;
                } elseif ($hasIn) {
                    $summary['present']++;
                    if (! $hasOut && ! $isToday) {
                        $rowType = 'incomplete';
                        $statusLabel = __('hrppn.my_attendance.types.incomplete');
                        $statusColor = 'warning';
                        $summary['incomplete']++;
                    } elseif ($log->late_minutes > 0) {
                        $rowType = 'late';
                        $statusLabel = AttendanceStatus::Late->getLabel();
                        $statusColor = 'warning';
                        $statusSub = "+{$log->late_minutes}m";
                        $summary['late']++;
                    } elseif ($log->early_leave_minutes > 0) {
                        $rowType = 'early_leave';
                        $statusLabel = AttendanceStatus::EarlyLeave->getLabel();
                        $statusColor = 'warning';
                        $statusSub = "-{$log->early_leave_minutes}m";
                    } else {
                        $rowType = 'present';
                        $statusLabel = AttendanceStatus::Present->getLabel();
                        $statusColor = 'success';
                    }
                } elseif ($log !== null && $log->note_category !== null) {
                    $rowType = 'noted';
                    $statusLabel = $log->note_category->getLabel();
                    $statusColor = $log->note_category->getColor();
                } elseif ($isWeekend) {
                    $rowType = 'weekend';
                    $statusLabel = __('hrppn.my_attendance.types.weekend');
                    $statusColor = 'gray';
                } elseif ($isFuture) {
                    $rowType = 'future';
                    $statusLabel = '-';
                    $statusColor = 'gray';
                } else {
                    $rowType = 'missing';
                    $statusLabel = __('hrppn.my_attendance.types.no_record');
                    $statusColor = 'danger';
                    if (! $isToday) {
                        $summary['missing']++;
                    }
                }

                $monthlyRows[] = [
                    'date_str' => $dateStr,
                    'date_display' => $day->format('d/m/Y'),
                    'day_name' => $day->locale($locale)->translatedFormat('l'),
                    'is_today' => $isToday,
                    'row_type' => $rowType,
                    'log_id' => $log?->getKey(),
                    'clock_in_display' => $hasIn ? $log->clock_in_at->timezone('Asia/Kuala_Lumpur')->format('g:i A') : null,
                    'clock_in_location' => $hasIn ? $geocoder->resolveForLog($log, 'in') : null,
                    'clock_out_display' => $hasOut ? $log->clock_out_at->timezone('Asia/Kuala_Lumpur')->format('g:i A') : null,
                    'clock_out_location' => $hasOut ? $geocoder->resolveForLog($log, 'out') : null,
                    'hours_display' => $hoursWorked !== null ? number_format($hoursWorked, 2) : ($hasIn && ! $hasOut ? '0' : null),
                    'holiday_name' => $holiday?->localized_name,
                    'leave_name' => $leave?->leaveType->localized_name,
                    'note_category_label' => ($hasIn && $log->note_category !== null) ? $log->note_category->getLabel() : null,
                    'note_category_color' => ($hasIn && $log->note_category !== null) ? $log->note_category->getColor() : 'gray',
                    'destination' => $log?->destination,
                    'notes' => $log?->notes,
                    'has_note' => $hasNote,
                    'status_label' => $statusLabel,
                    'status_color' => $statusColor,
                    'status_sub' => $statusSub,
                ];
            }
        }

        $summary['total_hours'] = round($summary['total_hours'], 2);

        $months = [];
        for ($m = 1; $m <= 12; $m++) {
            $months[$m] = CarbonImmutable::createFromDate(2026, $m, 1)
                ->locale($locale)
                ->translatedFormat('F');
        }

        $years = range($now->year + 1, max(2020, $now->year - 5));

        return [
            'employment' => $employment,
            'today' => $today,
            'todayLog' => $todayLog,
            'monthlyRows' => $monthlyRows,
            'monthLabel' => $monthLabel,
            'isCurrentMonth' => $isCurrentMonth,
            'months' => $months,
            'years' => $years,
            'summary' => $summary,
        ];
    }

    protected function resolveSelectedMonthDate(): CarbonImmutable
    {
        $now = CarbonImmutable::now('Asia/Kuala_Lumpur');
        $year = ($this->selectedYear >= 2020 && $this->selectedYear <= 2050) ? $this->selectedYear : $now->year;
        $month = ($this->selectedMonth >= 1 && $this->selectedMonth <= 12) ? $this->selectedMonth : $now->month;

        return CarbonImmutable::createFromDate($year, $month, 1, 'Asia/Kuala_Lumpur');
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
