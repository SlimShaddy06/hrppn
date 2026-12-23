<?php

declare(strict_types=1);

namespace App\Filament\Resources\AttendanceLogs\Pages;

use App\Enums\AttendanceStatus;
use App\Enums\EmploymentStatus;
use App\Enums\LeaveStatus;
use App\Filament\Resources\AttendanceLogs\AttendanceLogResource;
use App\Models\AttendanceLog;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employment;
use App\Models\LeaveApplication;
use App\Models\PublicHoliday;
use App\Services\Attendance\AttendanceService;
use App\Services\Attendance\ReverseGeocoderService;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Url;
use Throwable;

class ListAttendanceLogs extends ListRecords
{
    protected static string $resource = AttendanceLogResource::class;

    #[Url(as: 'view')]
    public string $activeView = 'daily';

    #[Url(as: 'date')]
    public string $selectedDate = '';

    #[Url(as: 'dept')]
    public string $selectedDepartment = '';

    #[Url(as: 'status')]
    public string $selectedStatus = '';

    public string $search = '';

    public string $dailySortBy = 'name';

    public string $dailySortDir = 'asc';

    public function mount(): void
    {
        parent::mount();

        if (! in_array($this->activeView, ['daily', 'logs'], true)) {
            $this->activeView = 'daily';
        }

        if ($this->selectedDate === '') {
            $this->selectedDate = CarbonImmutable::now('Asia/Kuala_Lumpur')->toDateString();
        }
    }

    public function setActiveView(string $view): void
    {
        if (in_array($view, ['daily', 'logs'], true)) {
            $this->activeView = $view;
        }
    }

    public function previousDay(): void
    {
        $this->selectedDate = $this->resolveSelectedDate()->subDay()->toDateString();
    }

    public function nextDay(): void
    {
        $this->selectedDate = $this->resolveSelectedDate()->addDay()->toDateString();
    }

    public function goToday(): void
    {
        $this->selectedDate = CarbonImmutable::now('Asia/Kuala_Lumpur')->toDateString();
    }

    public function filterByStatus(string $status): void
    {
        if ($status === '' || $this->selectedStatus === $status) {
            $this->selectedStatus = '';

            return;
        }

        $this->selectedStatus = $status;
    }

    public function sortDailyBy(string $column): void
    {
        $allowed = ['name', 'department', 'clock_in', 'clock_out', 'late_minutes', 'status'];
        if (! in_array($column, $allowed, true)) {
            return;
        }

        if ($this->dailySortBy === $column) {
            $this->dailySortDir = $this->dailySortDir === 'asc' ? 'desc' : 'asc';

            return;
        }

        $this->dailySortBy = $column;
        $this->dailySortDir = $column === 'late_minutes' ? 'desc' : 'asc';
    }

    public function deleteDailyLogAction(): Action
    {
        return Action::make('deleteDailyLog')
            ->requiresConfirmation()
            ->modalIcon('heroicon-o-trash')
            ->color('danger')
            ->modalHeading(function (array $arguments): string {
                $logId = (int) ($arguments['logId'] ?? 0);
                /** @var AttendanceLog|null $log */
                $log = $logId > 0 ? AttendanceLog::query()->with('employee')->find($logId) : null;

                return $log !== null
                    ? __('filament-actions::delete.single.modal.heading', ['label' => $log->employee->full_name])
                    : __('filament-actions::delete.single.label');
            })
            ->modalDescription(__('hrppn.resources.attendance_log.actions.delete_warning'))
            ->modalSubmitActionLabel(__('filament-actions::delete.single.modal.actions.delete.label'))
            ->schema(AttendanceLogResource::passwordConfirmationSchema())
            ->action(function (array $arguments): void {
                $logId = (int) ($arguments['logId'] ?? 0);
                /** @var AttendanceLog $log */
                $log = AttendanceLog::query()->findOrFail($logId);

                abort_unless(Gate::allows('delete', $log), 403);

                $log->delete();

                Notification::make()
                    ->title(__('filament-actions::delete.single.notifications.deleted.title'))
                    ->success()
                    ->send();
            });
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                View::make('filament.resources.attendance-logs.daily-roster')
                    ->viewData(fn (): array => $this->getViewModeData()),
                EmbeddedTable::make()
                    ->visible(fn (): bool => $this->activeView === 'logs'),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('importBiometric')
                ->label(__('hrppn.resources.attendance_log.actions.import_csv'))
                ->icon('heroicon-o-arrow-up-tray')
                ->color('primary')
                ->schema([
                    FileUpload::make('file')
                        ->label(__('hrppn.resources.attendance_log.actions.csv_file'))
                        ->disk('private')
                        ->directory('attendance-imports')
                        ->acceptedFileTypes(['text/csv', 'text/plain'])
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $tenant = Filament::getTenant();
                    if (! $tenant instanceof Branch) {
                        return;
                    }

                    $path = (string) $data['file'];
                    $content = Storage::disk('private')->get($path);
                    $result = app(AttendanceService::class)->importBiometricCsv($tenant, $content);
                    Storage::disk('private')->delete($path);

                    Notification::make()
                        ->title(__('hrppn.resources.attendance_log.actions.imported_notice', [
                            'count' => $result['imported'],
                            'errors' => count($result['errors']),
                        ]))
                        ->status(count($result['errors']) > 0 ? 'warning' : 'success')
                        ->send();
                }),
        ];
    }

    protected function resolveSelectedDate(): CarbonImmutable
    {
        try {
            if ($this->selectedDate !== '') {
                return CarbonImmutable::parse($this->selectedDate, 'Asia/Kuala_Lumpur');
            }
        } catch (Throwable) {
            // Fall back to today when invalid date input is provided.
        }

        return CarbonImmutable::now('Asia/Kuala_Lumpur');
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewModeData(): array
    {
        if ($this->activeView !== 'daily') {
            return [
                'activeView' => $this->activeView,
            ];
        }

        /** @var Branch|null $branch */
        $branch = Filament::getTenant();
        $date = $this->resolveSelectedDate();
        $dateStr = $date->toDateString();

        /** @var Collection<int, Department> $departments */
        $departments = Department::query()
            ->select(['id', 'name_ms', 'name_en'])
            ->where('is_active', true)
            ->orderBy('name_ms')
            ->get();

        /** @var Collection<int, Employment> $employments */
        $employments = Employment::query()
            ->select(['id', 'employee_id', 'branch_id', 'department_id', 'staff_no'])
            ->with(['employee:id,full_name', 'department:id,name_ms,name_en'])
            ->where('is_archived', false)
            ->where('status', EmploymentStatus::Active->value)
            ->orderBy('staff_no')
            ->get();

        /** @var Collection<int, AttendanceLog> $logsByEmployment */
        $logsByEmployment = AttendanceLog::query()
            ->select([
                'id',
                'branch_id',
                'employment_id',
                'employee_id',
                'work_date',
                'clock_in_at',
                'clock_in_lat',
                'clock_in_lng',
                'clock_in_location',
                'clock_out_at',
                'clock_out_lat',
                'clock_out_lng',
                'clock_out_location',
                'late_minutes',
                'early_leave_minutes',
                'is_within_geofence',
                'status',
            ])
            ->with('branch:id,code,name,type,district,latitude,longitude')
            ->whereDate('work_date', $dateStr)
            ->get()
            ->keyBy('employment_id');

        /** @var Collection<int, LeaveApplication> $leavesByEmployment */
        $leavesByEmployment = LeaveApplication::query()
            ->select(['id', 'employment_id', 'leave_type_id'])
            ->with('leaveType:id,code,name_ms,name_en')
            ->where('status', LeaveStatus::Approved->value)
            ->whereDate('start_date', '<=', $dateStr)
            ->whereDate('end_date', '>=', $dateStr)
            ->get()
            ->keyBy('employment_id');

        $holiday = PublicHoliday::query()
            ->forBranch($branch?->getKey())
            ->where('is_active', true)
            ->whereDate('date', $dateStr)
            ->first();

        $weekendDays = $branch instanceof Branch
            ? array_map(static fn (string $day): string => strtolower($day), $branch->weekend_days)
            : ['friday', 'saturday'];
        $isRestDay = in_array(strtolower($date->englishDayOfWeek), $weekendDays, true);

        $geocoder = app(ReverseGeocoderService::class);
        $canDelete = Gate::allows('deleteAny', AttendanceLog::class);
        $deptFilter = is_numeric($this->selectedDepartment) ? (int) $this->selectedDepartment : null;

        $stats = [
            'total' => 0,
            'checked_in' => 0,
            'late' => 0,
            'on_leave' => 0,
            'not_checked_in' => 0,
            'not_checked_out' => 0,
        ];

        $rows = [];
        $searchNeedle = mb_strtolower(trim($this->search));

        foreach ($employments as $employment) {
            if ($deptFilter !== null && $employment->department_id !== $deptFilter) {
                continue;
            }

            /** @var AttendanceLog|null $log */
            $log = $logsByEmployment->get($employment->getKey());
            /** @var LeaveApplication|null $leave */
            $leave = $leavesByEmployment->get($employment->getKey());

            $hasClockIn = $log !== null && $log->clock_in_at !== null;
            $hasClockOut = $log !== null && $log->clock_out_at !== null;

            $stats['total']++;
            if ($hasClockIn) {
                $stats['checked_in']++;
                if ($log->late_minutes > 0) {
                    $stats['late']++;
                }
                if (! $hasClockOut) {
                    $stats['not_checked_out']++;
                }
            } elseif ($leave !== null) {
                $stats['on_leave']++;
            } else {
                $stats['not_checked_in']++;
            }

            if (! $this->matchesStatusFilter($log, $leave, $hasClockIn, $hasClockOut)) {
                continue;
            }

            $clockInLocation = $log !== null ? $geocoder->resolveForLog($log, 'in') : null;
            $clockOutLocation = $log !== null ? $geocoder->resolveForLog($log, 'out') : null;
            $fullName = $employment->employee->full_name;
            $staffNo = $employment->staff_no;
            $department = $employment->department;
            $departmentName = $department !== null ? $department->localized_name : '-';

            if ($searchNeedle !== '') {
                $haystack = mb_strtolower(implode(' ', array_filter([
                    $fullName,
                    $staffNo,
                    $departmentName,
                    $clockInLocation,
                    $clockOutLocation,
                ])));
                if (! str_contains($haystack, $searchNeedle)) {
                    continue;
                }
            }

            if ($hasClockIn) {
                $statusKey = $log->status->value;
                $statusLabel = $log->status->getLabel();
                $statusColor = $log->status->getColor();
                $statusSub = null;
                $statusPriority = match ($log->status) {
                    AttendanceStatus::Late => 2,
                    AttendanceStatus::EarlyLeave => 3,
                    default => 4,
                };
            } elseif ($leave !== null) {
                $statusKey = 'on_leave';
                $statusLabel = __('hrppn.resources.attendance_log.statuses.on_leave');
                $statusColor = 'info';
                $statusSub = $leave->leaveType->localized_name;
                $statusPriority = 5;
            } else {
                $statusKey = 'not_checked_in';
                $statusLabel = __('hrppn.resources.attendance_log.statuses.not_checked_in');
                $statusColor = 'danger';
                $statusSub = null;
                $statusPriority = 1;
            }

            $rows[] = [
                'employment_id' => $employment->getKey(),
                'log_id' => $log?->getKey(),
                'staff_no' => $staffNo,
                'full_name' => $fullName,
                'department' => $departmentName,
                'clock_in_time' => $log?->clock_in_at?->timezone('Asia/Kuala_Lumpur')->format('H:i'),
                'clock_in_sort' => ($log !== null && $log->clock_in_at !== null) ? $log->clock_in_at->timestamp : PHP_INT_MAX,
                'clock_in_location' => $clockInLocation,
                'clock_in_coords' => $log !== null && $log->clock_in_lat !== null && $log->clock_in_lng !== null
                    ? number_format($log->clock_in_lat, 5, '.', '').', '.number_format($log->clock_in_lng, 5, '.', '')
                    : null,
                'clock_out_time' => $log?->clock_out_at?->timezone('Asia/Kuala_Lumpur')->format('H:i'),
                'clock_out_sort' => ($log !== null && $log->clock_out_at !== null) ? $log->clock_out_at->timestamp : PHP_INT_MAX,
                'clock_out_location' => $clockOutLocation,
                'clock_out_coords' => $log !== null && $log->clock_out_lat !== null && $log->clock_out_lng !== null
                    ? number_format($log->clock_out_lat, 5, '.', '').', '.number_format($log->clock_out_lng, 5, '.', '')
                    : null,
                'late_minutes' => $log !== null ? $log->late_minutes : 0,
                'early_leave_minutes' => $log !== null ? $log->early_leave_minutes : 0,
                'is_within_geofence' => $log !== null ? $log->is_within_geofence : true,
                'status_key' => $statusKey,
                'status_label' => $statusLabel,
                'status_color' => $statusColor,
                'status_sub' => $statusSub,
                'status_priority' => $statusPriority,
                'can_delete' => $canDelete && $log !== null && Gate::allows('delete', $log),
            ];
        }

        $rows = $this->sortDailyRows($rows);

        return [
            'activeView' => $this->activeView,
            'date' => $date,
            'dateStr' => $dateStr,
            'isToday' => $dateStr === CarbonImmutable::now('Asia/Kuala_Lumpur')->toDateString(),
            'isRestDay' => $isRestDay,
            'holidayName' => $holiday?->localized_name,
            'departments' => $departments,
            'stats' => $stats,
            'rows' => $rows,
            'statusOptions' => $this->dailyStatusOptions(),
        ];
    }

    protected function matchesStatusFilter(
        ?AttendanceLog $log,
        ?LeaveApplication $leave,
        bool $hasClockIn,
        bool $hasClockOut,
    ): bool {
        return match ($this->selectedStatus) {
            '' => true,
            'checked_in' => $hasClockIn,
            'not_checked_in' => ! $hasClockIn && $leave === null,
            'on_leave' => ! $hasClockIn && $leave !== null,
            'not_checked_out' => $hasClockIn && ! $hasClockOut,
            default => $hasClockIn && $log !== null && $log->status->value === $this->selectedStatus,
        };
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    protected function sortDailyRows(array $rows): array
    {
        $dir = $this->dailySortDir === 'desc' ? -1 : 1;

        usort($rows, function (array $a, array $b) use ($dir): int {
            $cmp = match ($this->dailySortBy) {
                'department' => strcasecmp((string) $a['department'], (string) $b['department']),
                'clock_in' => ($a['clock_in_sort'] <=> $b['clock_in_sort']),
                'clock_out' => ($a['clock_out_sort'] <=> $b['clock_out_sort']),
                'late_minutes' => ($a['late_minutes'] <=> $b['late_minutes']),
                'status' => ($a['status_priority'] <=> $b['status_priority']),
                default => strcasecmp((string) $a['full_name'], (string) $b['full_name']),
            };

            if ($cmp !== 0) {
                return $cmp * $dir;
            }

            return strcasecmp((string) $a['full_name'], (string) $b['full_name']);
        });

        return $rows;
    }

    /**
     * @return array<string, string>
     */
    protected function dailyStatusOptions(): array
    {
        return [
            '' => __('hrppn.resources.attendance_log.statuses.all'),
            'not_checked_in' => __('hrppn.resources.attendance_log.statuses.not_checked_in'),
            'checked_in' => __('hrppn.resources.attendance_log.statuses.checked_in'),
            'not_checked_out' => __('hrppn.resources.attendance_log.statuses.not_checked_out'),
            'on_leave' => __('hrppn.resources.attendance_log.statuses.on_leave'),
            ...AttendanceStatus::options(),
        ];
    }
}
