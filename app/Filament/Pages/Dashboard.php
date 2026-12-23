<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\BranchType;
use App\Enums\ClaimStatus;
use App\Enums\EmploymentStatus;
use App\Enums\LeaveStatus;
use App\Enums\OvertimeStatus;
use App\Enums\PayrollStatus;
use App\Enums\ProfileUpdateStatus;
use App\Enums\SystemRole;
use App\Enums\Tp1Status;
use App\Enums\TransferStatus;
use App\Filament\Resources\Activities\ActivityResource;
use App\Filament\Resources\BranchTransfers\BranchTransferResource;
use App\Filament\Resources\CalendarEvents\CalendarEventResource;
use App\Filament\Resources\Claims\ClaimResource;
use App\Filament\Resources\Employments\EmploymentResource;
use App\Filament\Resources\LeaveApplications\LeaveApplicationResource;
use App\Filament\Resources\MyClaims\MyClaimResource;
use App\Filament\Resources\MyLeaves\MyLeaveResource;
use App\Filament\Resources\MyOvertimes\MyOvertimeResource;
use App\Filament\Resources\MyPayslips\MyPayslipResource;
use App\Filament\Resources\OvertimeRequests\OvertimeRequestResource;
use App\Filament\Resources\PayrollRuns\PayrollRunResource;
use App\Filament\Resources\Positions\PositionResource;
use App\Filament\Resources\ProfileUpdateRequests\ProfileUpdateRequestResource;
use App\Filament\Resources\Tp1Declarations\Tp1DeclarationResource;
use App\Models\Activity;
use App\Models\Branch;
use App\Models\BranchTransfer;
use App\Models\CalendarEvent;
use App\Models\Claim;
use App\Models\Department;
use App\Models\EmployeeDocument;
use App\Models\Employment;
use App\Models\EmploymentType;
use App\Models\LeaveApplication;
use App\Models\LeaveEntitlement;
use App\Models\OvertimeRequest;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\Position;
use App\Models\ProfileUpdateRequest;
use App\Models\PublicHoliday;
use App\Models\ServiceEvent;
use App\Models\Tp1Declaration;
use App\Models\User;
use App\Support\BranchContext;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Dashboard as BaseDashboard;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class Dashboard extends BaseDashboard
{
    protected string $view = 'filament.pages.dashboard';

    public int $weekOffset = 0;

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function previousWeek(): void
    {
        $this->weekOffset--;
    }

    public function nextWeek(): void
    {
        $this->weekOffset++;
    }

    public function currentWeek(): void
    {
        $this->weekOffset = 0;
    }

    public function createCalendarEventAction(): Action
    {
        return Action::make('createCalendarEvent')
            ->label(__('hrppn.dashboard.add_calendar_event'))
            ->icon('heroicon-o-plus')
            ->size('xs')
            ->color('primary')
            ->visible(fn (): bool => $this->isCurrentUserAdmin())
            ->schema([
                TextInput::make('title')
                    ->label(__('hrppn.resources.calendar_event.fields.title'))
                    ->required()
                    ->maxLength(255),
                DatePicker::make('event_date')
                    ->label(__('hrppn.resources.calendar_event.fields.event_date'))
                    ->required()
                    ->default(CarbonImmutable::now('Asia/Kuala_Lumpur')->toDateString()),
                DatePicker::make('end_date')
                    ->label(__('hrppn.resources.calendar_event.fields.end_date'))
                    ->afterOrEqual('event_date'),
                Select::make('color')
                    ->label(__('hrppn.resources.calendar_event.fields.color'))
                    ->options([
                        'cobalt' => __('hrppn.resources.calendar_event.colors.cobalt'),
                        'teal' => __('hrppn.resources.calendar_event.colors.teal'),
                        'accent' => __('hrppn.resources.calendar_event.colors.accent'),
                        'navy' => __('hrppn.resources.calendar_event.colors.navy'),
                    ])
                    ->default('cobalt')
                    ->required(),
                Toggle::make('is_global')
                    ->label(__('hrppn.resources.calendar_event.fields.is_global'))
                    ->default(false)
                    ->visible(fn (): bool => $this->canManageGlobalCalendarEvents()),
                Textarea::make('description')
                    ->label(__('hrppn.resources.calendar_event.fields.description'))
                    ->rows(2),
            ])
            ->action(function (array $data): void {
                /** @var User|null $actor */
                $actor = Auth::user();
                if ($actor === null || ! $this->isCurrentUserAdmin()) {
                    return;
                }

                $isGlobal = (bool) ($data['is_global'] ?? false);
                $branchId = ($isGlobal && $this->canManageGlobalCalendarEvents())
                    ? null
                    : app(BranchContext::class)->id();

                CalendarEvent::query()->create([
                    'branch_id' => $branchId,
                    'title' => (string) $data['title'],
                    'event_date' => $data['event_date'],
                    'end_date' => $data['end_date'] ?? null,
                    'color' => (string) ($data['color'] ?? 'cobalt'),
                    'description' => $data['description'] ?? null,
                ]);

                Notification::make()
                    ->title(__('hrppn.dashboard.calendar_event_created'))
                    ->success()
                    ->send();
            });
    }

    protected function canManageGlobalCalendarEvents(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();

        return $user !== null && $user->isStateWideUser();
    }

    protected function isCurrentUserAdmin(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();

        return $user !== null && ($user->isStateWideUser() || $user->hasRole([
            SystemRole::HrPpn->value,
            SystemRole::BranchAdmin->value,
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        /** @var User|null $user */
        $user = Auth::user();
        /** @var Branch|null $tenant */
        $tenant = Filament::getTenant();

        $now = CarbonImmutable::now('Asia/Kuala_Lumpur');
        $isHqView = $user !== null
            && $user->isStateWideUser()
            && $tenant instanceof Branch
            && $tenant->type === BranchType::PPN;

        $isAdminView = $user !== null && ($user->isStateWideUser() || $user->hasRole([
            SystemRole::HrPpn->value,
            SystemRole::BranchAdmin->value,
        ]));

        $greetingKey = match (true) {
            $now->hour < 12 => 'hrppn.dashboard.greeting_morning',
            $now->hour < 18 => 'hrppn.dashboard.greeting_afternoon',
            default => 'hrppn.dashboard.greeting_evening',
        };

        $greeting = __($greetingKey, ['name' => $user !== null ? $user->name : '']);
        $roleLabel = $this->resolveUserRoleLabel($user, $tenant instanceof Branch ? $tenant : null);

        $weekStart = $now->startOfWeek()->addWeeks($this->weekOffset);
        $weekEnd = $weekStart->endOfWeek();
        $weekendDays = $tenant instanceof Branch ? $tenant->weekend_days : ['friday', 'saturday'];

        $calendarDays = $this->buildCalendarDays(
            weekStart: $weekStart,
            weekendDays: $weekendDays,
            isHqView: $isHqView,
            isAdminView: $isAdminView,
            branchId: $tenant instanceof Branch ? $tenant->getKey() : null,
        );

        if (! $isAdminView) {
            $linkedEmployment = $user !== null
                ? Employment::query()
                    ->with(['employee', 'department', 'position', 'employmentType'])
                    ->where('is_archived', false)
                    ->whereHas('employee', fn ($q) => $q->where('user_id', $user->getKey()))
                    ->first()
                : null;

            $latestPayslip = $user !== null
                ? PayrollItem::query()
                    ->withoutGlobalScope('branch')
                    ->with(['payrollRun', 'branch'])
                    ->whereHas('employee', fn ($q) => $q->where('user_id', $user->getKey()))
                    ->whereHas('payrollRun', fn ($q) => $q->whereIn('status', [
                        PayrollStatus::Approved->value,
                        PayrollStatus::Locked->value,
                    ]))
                    ->orderByDesc('id')
                    ->first()
                : null;

            $annualLeaveEntitlement = $linkedEmployment !== null
                ? LeaveEntitlement::query()
                    ->withoutGlobalScope('branch')
                    ->where('employment_id', $linkedEmployment->getKey())
                    ->where('year', $now->year)
                    ->whereHas('leaveType', fn ($q) => $q->where('code', 'AL'))
                    ->first()
                : null;

            return [
                'isAdminView' => false,
                'isHqView' => false,
                'greeting' => $greeting,
                'roleLabel' => $roleLabel,
                'tenant' => $tenant,
                'now' => $now,
                'weekStart' => $weekStart,
                'weekEnd' => $weekEnd,
                'calendarDays' => $calendarDays,
                'linkedEmployment' => $linkedEmployment,
                'latestPayslip' => $latestPayslip,
                'latestPayslipPrintUrl' => $latestPayslip !== null ? route('payroll.payslip.print', $latestPayslip) : null,
                'myPayslipsUrl' => MyPayslipResource::getUrl('index'),
                'annualLeaveAvailable' => $annualLeaveEntitlement?->available_days,
                'myLeavesUrl' => MyLeaveResource::getUrl('index'),
                'applyLeaveUrl' => MyLeaveResource::getUrl('create'),
                'myProfileUrl' => MyProfile::getUrl(),
                'myOvertimesUrl' => MyOvertimeResource::getUrl('index'),
                'myClaimsUrl' => MyClaimResource::getUrl('index'),
                'myAttendanceUrl' => MyAttendance::getUrl(),
                'myTp1Url' => MyTp1::getUrl(),
                'isSupervisor' => SupervisorApprovals::canAccess(),
                'supervisorApprovalsUrl' => SupervisorApprovals::canAccess() ? SupervisorApprovals::getUrl() : null,
            ];
        }

        // 1. Total Staff & Vertical Bar Chart (by PPK in HQ view, or by Department in PPK view)
        $employmentBaseQuery = Employment::query()->where('is_archived', false);
        if ($isHqView) {
            $employmentBaseQuery->withoutGlobalScope('branch');
        }

        $employmentStats = (clone $employmentBaseQuery)
            ->selectRaw('COUNT(*) as total_count')
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as active_count', [EmploymentStatus::Active->value])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as unpaid_leave_count', [EmploymentStatus::UnpaidLeave->value])
            ->selectRaw('SUM(CASE WHEN status = ? AND position_id IS NOT NULL THEN 1 ELSE 0 END) as filled_headcount', [EmploymentStatus::Active->value])
            ->first();

        $totalEmployments = (int) ($employmentStats?->getAttribute('total_count') ?? 0);
        $activeStaffCount = (int) ($employmentStats?->getAttribute('active_count') ?? 0);
        $unpaidLeaveCount = (int) ($employmentStats?->getAttribute('unpaid_leave_count') ?? 0);
        $otherStatusCount = max(0, $totalEmployments - $activeStaffCount - $unpaidLeaveCount);

        $barData = $this->buildStaffBreakdownBars($isHqView);
        $maxBarValue = max(1, (int) collect($barData)->max('count'));

        // 2. Positions & Employment Type Breakdown
        $positionQuery = Position::query()->where('is_active', true);
        if ($isHqView) {
            $positionQuery->withoutGlobalScope('branch');
        }
        $approvedHeadcount = (int) $positionQuery->sum('approved_headcount');
        $filledHeadcount = (int) ($employmentStats?->getAttribute('filled_headcount') ?? 0);

        $headcountPct = $approvedHeadcount > 0
            ? (int) min(100, round(($filledHeadcount / $approvedHeadcount) * 100))
            : 0;
        $activeRatePct = $totalEmployments > 0
            ? (int) min(100, round(($activeStaffCount / $totalEmployments) * 100))
            : 0;

        $employmentTypeBreakdown = $this->buildEmploymentTypeBreakdown($isHqView);

        // 3. Recent Events / Audit Feed
        $recentItems = $this->buildRecentItems($isHqView);

        // 4. Pending Transfers & Upcoming Alerts
        $alerts = $this->buildPendingAndAlerts($isHqView);

        // 5. Approval Menu Tiles & Pending Counts
        $approvalTiles = $this->buildApprovalTiles($isHqView);
        $approvalTotal = array_sum(array_column($approvalTiles, 'count'));

        return [
            'isAdminView' => true,
            'isHqView' => $isHqView,
            'greeting' => $greeting,
            'roleLabel' => $roleLabel,
            'tenant' => $tenant,
            'now' => $now,
            'approvalTiles' => $approvalTiles,
            'approvalTotal' => $approvalTotal,
            'totalStaff' => $activeStaffCount,
            'totalEmployments' => $totalEmployments,
            'unpaidLeaveCount' => $unpaidLeaveCount,
            'otherStatusCount' => $otherStatusCount,
            'barData' => $barData,
            'maxBarValue' => $maxBarValue,
            'approvedHeadcount' => $approvedHeadcount,
            'filledHeadcount' => $filledHeadcount,
            'headcountPct' => $headcountPct,
            'activeRatePct' => $activeRatePct,
            'employmentTypeBreakdown' => $employmentTypeBreakdown,
            'recentItems' => $recentItems,
            'weekStart' => $weekStart,
            'weekEnd' => $weekEnd,
            'calendarDays' => $calendarDays,
            'alerts' => $alerts,
            'employmentsUrl' => EmploymentResource::getUrl('index'),
            'positionsUrl' => PositionResource::getUrl('index'),
            'activitiesUrl' => ActivityResource::getUrl('index'),
            'transfersUrl' => BranchTransferResource::getUrl('index'),
            'calendarEventsUrl' => CalendarEventResource::canViewAny() ? CalendarEventResource::getUrl('index') : null,
        ];
    }

    protected function resolveUserRoleLabel(?User $user, ?Branch $tenant): string
    {
        if ($user === null) {
            return '';
        }

        $roleName = $user->getRoleNames()->first();
        if (is_string($roleName)) {
            return SystemRole::tryFrom($roleName)?->getLabel() ?? $roleName;
        }

        if ($user->isSuperAdmin() || $user->isStateWideUser()) {
            return SystemRole::SuperAdmin->getLabel();
        }

        return $tenant !== null ? SystemRole::Staff->getLabel() : '';
    }

    /**
     * @return list<array{label: string, short: string, count: int}>
     */
    protected function buildStaffBreakdownBars(bool $isHqView): array
    {
        if ($isHqView) {
            $counts = Employment::query()
                ->withoutGlobalScope('branch')
                ->where('is_archived', false)
                ->where('status', EmploymentStatus::Active->value)
                ->selectRaw('branch_id, count(*) as aggregate')
                ->groupBy('branch_id')
                ->pluck('aggregate', 'branch_id');

            return Branch::query()
                ->select(['id', 'type', 'code', 'name'])
                ->where('is_active', true)
                ->orderByRaw("CASE WHEN type = 'PPN' THEN 0 ELSE 1 END")
                ->orderBy('code')
                ->get()
                ->map(fn (Branch $branch): array => [
                    'label' => $branch->name,
                    'short' => $branch->code,
                    'count' => (int) ($counts[$branch->getKey()] ?? 0),
                ])
                ->all();
        }

        $counts = Employment::query()
            ->where('is_archived', false)
            ->where('status', EmploymentStatus::Active->value)
            ->selectRaw('department_id, count(*) as aggregate')
            ->groupBy('department_id')
            ->pluck('aggregate', 'department_id');

        return Department::query()
            ->select(['id', 'code', 'name_ms', 'name_en'])
            ->where('is_active', true)
            ->orderBy('code')
            ->get()
            ->map(fn (Department $department): array => [
                'label' => $department->localized_name,
                'short' => $department->code,
                'count' => (int) ($counts[$department->getKey()] ?? 0),
            ])
            ->all();
    }

    /**
     * @return list<array{label: string, count: int}>
     */
    protected function buildEmploymentTypeBreakdown(bool $isHqView): array
    {
        $query = Employment::query()
            ->where('is_archived', false)
            ->where('status', EmploymentStatus::Active->value);

        if ($isHqView) {
            $query->withoutGlobalScope('branch');
        }

        $counts = $query
            ->selectRaw('employment_type_id, count(*) as aggregate')
            ->groupBy('employment_type_id')
            ->pluck('aggregate', 'employment_type_id');

        return EmploymentType::query()
            ->select(['id', 'name_ms', 'name_en'])
            ->where('is_active', true)
            ->orderBy('id')
            ->get()
            ->map(fn (EmploymentType $type): array => [
                'label' => $type->localized_name,
                'count' => (int) ($counts[$type->getKey()] ?? 0),
            ])
            ->all();
    }

    /**
     * @return list<array{month: string, day: string, year: string, title: string, subtitle: string}>
     */
    protected function buildRecentItems(bool $isHqView): array
    {
        $eventQuery = ServiceEvent::query()
            ->select(['id', 'employee_id', 'employment_id', 'event_date', 'title'])
            ->with(['employee:id,full_name', 'employment:id,staff_no'])
            ->latest('event_date')
            ->latest('id')
            ->limit(5);

        if ($isHqView) {
            $eventQuery->withoutGlobalScope('branch');
        }

        $events = $eventQuery->get();

        if ($events->isNotEmpty()) {
            return $events->map(fn (ServiceEvent $event): array => [
                'month' => strtoupper($event->event_date->locale(app()->getLocale())->shortMonthName),
                'day' => $event->event_date->format('d'),
                'year' => $event->event_date->format('Y'),
                'title' => $event->title,
                'subtitle' => trim(($event->employee->full_name ?? '').' • '.($event->employment->staff_no ?? '')),
            ])->all();
        }

        $activityQuery = Activity::query()
            ->with('causer')
            ->latest('id')
            ->limit(5);

        if ($isHqView) {
            $activityQuery->withoutGlobalScope('branch');
        }

        $items = [];
        foreach ($activityQuery->get() as $activity) {
            $createdAt = $activity->created_at ?? now();
            $causer = $activity->causer;

            $items[] = [
                'month' => strtoupper($createdAt->locale(app()->getLocale())->shortMonthName),
                'day' => $createdAt->format('d'),
                'year' => $createdAt->format('Y'),
                'title' => (string) $activity->description,
                'subtitle' => $causer instanceof User ? $causer->name : 'System',
            ];
        }

        return $items;
    }

    /**
     * @param  array<int, string>  $weekendDays
     * @return list<array{date: CarbonImmutable, isToday: bool, isRestDay: bool, events: list<array{label: string, color: string}>}>
     */
    protected function buildCalendarDays(CarbonImmutable $weekStart, array $weekendDays, bool $isHqView, bool $isAdminView, ?int $branchId = null): array
    {
        $weekEnd = $weekStart->endOfWeek();
        $todayString = CarbonImmutable::now('Asia/Kuala_Lumpur')->toDateString();

        /** @var array<string, list<array{label: string, color: string}>> $eventsByDate */
        $eventsByDate = [];

        $holidays = PublicHoliday::query()
            ->where('is_active', true)
            ->whereBetween('date', [$weekStart->toDateString(), $weekEnd->toDateString()])
            ->forBranch($isHqView ? null : $branchId)
            ->get();

        foreach ($holidays as $holiday) {
            $eventsByDate[$holiday->date->toDateString()][] = [
                'label' => $holiday->localized_name.' ('.__('hrppn.dashboard.public_holiday_label').')',
                'color' => 'teal',
            ];
        }

        $calendarEvents = CalendarEvent::query()
            ->select(['id', 'branch_id', 'title', 'event_date', 'end_date', 'color'])
            ->with('branch:id,code')
            ->inDateRange($weekStart, $weekEnd)
            ->forBranch($isHqView ? null : $branchId)
            ->orderBy('event_date')
            ->get();

        foreach ($calendarEvents as $calendarEvent) {
            $startDay = $calendarEvent->event_date->toImmutable();
            $endDay = ($calendarEvent->end_date ?? $calendarEvent->event_date)->toImmutable();
            $cursor = $startDay->lt($weekStart) ? $weekStart : $startDay;
            $limit = $endDay->gt($weekEnd) ? $weekEnd : $endDay;

            $prefix = ($isHqView && $calendarEvent->branch !== null)
                ? '['.$calendarEvent->branch->code.'] '
                : '';

            while ($cursor->lte($limit)) {
                $eventsByDate[$cursor->toDateString()][] = [
                    'label' => $prefix.$calendarEvent->title,
                    'color' => $calendarEvent->color,
                ];
                $cursor = $cursor->addDay();
            }
        }

        if ($isAdminView) {
            $milestoneQuery = Employment::query()
                ->select(['id', 'employee_id', 'staff_no', 'probation_ends_at', 'contract_ends_at', 'retirement_date'])
                ->with('employee:id,full_name')
                ->where('is_archived', false)
                ->where(function ($q) use ($weekStart, $weekEnd): void {
                    $q->whereBetween('probation_ends_at', [$weekStart->toDateString(), $weekEnd->toDateString()])
                        ->orWhereBetween('contract_ends_at', [$weekStart->toDateString(), $weekEnd->toDateString()])
                        ->orWhereBetween('retirement_date', [$weekStart->toDateString(), $weekEnd->toDateString()]);
                });

            if ($isHqView) {
                $milestoneQuery->withoutGlobalScope('branch');
            }

            foreach ($milestoneQuery->get() as $emp) {
                $name = $emp->employee->full_name ?? $emp->staff_no;

                if ($emp->probation_ends_at !== null && $emp->probation_ends_at->between($weekStart, $weekEnd)) {
                    $eventsByDate[$emp->probation_ends_at->toDateString()][] = [
                        'label' => $name.' ('.__('hrppn.dashboard.probation_end_label').')',
                        'color' => 'navy',
                    ];
                }
                if ($emp->contract_ends_at !== null && $emp->contract_ends_at->between($weekStart, $weekEnd)) {
                    $eventsByDate[$emp->contract_ends_at->toDateString()][] = [
                        'label' => $name.' ('.__('hrppn.dashboard.contract_end_label').')',
                        'color' => 'accent',
                    ];
                }
                if ($emp->retirement_date !== null && $emp->retirement_date->between($weekStart, $weekEnd)) {
                    $eventsByDate[$emp->retirement_date->toDateString()][] = [
                        'label' => $name.' ('.__('hrppn.dashboard.retirement_label').')',
                        'color' => 'teal',
                    ];
                }
            }

            $transferQuery = BranchTransfer::query()
                ->select(['id', 'employee_id', 'to_branch_id', 'effective_date'])
                ->with(['employee:id,full_name', 'toBranch:id,code'])
                ->whereBetween('effective_date', [$weekStart->toDateString(), $weekEnd->toDateString()]);

            if ($isHqView) {
                $transferQuery->withoutGlobalScope('branch');
            }

            foreach ($transferQuery->get() as $transfer) {
                $eventsByDate[$transfer->effective_date->toDateString()][] = [
                    'label' => ($transfer->employee->full_name ?? '').' → '.($transfer->toBranch->code ?? ''),
                    'color' => 'cobalt',
                ];
            }
        }

        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $day = $weekStart->addDays($i);
            $daySlug = strtolower($day->englishDayOfWeek);
            $dateKey = $day->toDateString();

            $days[] = [
                'date' => $day,
                'isToday' => $dateKey === $todayString,
                'isRestDay' => in_array($daySlug, $weekendDays, true),
                'events' => $eventsByDate[$dateKey] ?? [],
            ];
        }

        return $days;
    }

    /**
     * @return list<array{name: string, detail: string, date: string, badge: string, url: string}>
     */
    protected function buildPendingAndAlerts(bool $isHqView): array
    {
        $alerts = [];

        $transferQuery = BranchTransfer::query()
            ->select(['id', 'employee_id', 'to_branch_id', 'effective_date', 'status'])
            ->with(['employee:id,full_name', 'toBranch:id,code'])
            ->where('status', TransferStatus::Pending->value)
            ->latest('id')
            ->limit(4);

        if ($isHqView) {
            $transferQuery->withoutGlobalScope('branch');
        }

        foreach ($transferQuery->get() as $transfer) {
            $alerts[] = [
                'name' => $transfer->employee->full_name ?? '-',
                'detail' => __('hrppn.dashboard.pending_transfer_label', ['branch' => $transfer->toBranch->code ?? '-']),
                'date' => $transfer->effective_date->format('d M Y'),
                'badge' => 'warning',
                'url' => BranchTransferResource::getUrl('index'),
            ];
        }

        $leaveQuery = LeaveApplication::query()
            ->select(['id', 'employee_id', 'leave_type_id', 'days_count', 'start_date', 'status', 'applied_at'])
            ->with(['employee:id,full_name', 'leaveType:id,name_ms,name_en'])
            ->where('status', LeaveStatus::Pending->value)
            ->latest('applied_at')
            ->limit(4);

        if ($isHqView) {
            $leaveQuery->withoutGlobalScope('branch');
        }

        foreach ($leaveQuery->get() as $leaveApp) {
            $alerts[] = [
                'name' => $leaveApp->employee->full_name ?? '-',
                'detail' => __('hrppn.dashboard.pending_leave_label', ['days' => number_format($leaveApp->days_count, 1)]),
                'date' => $leaveApp->start_date->format('d M Y'),
                'badge' => 'warning',
                'url' => LeaveApplicationResource::getUrl('index'),
            ];
        }

        $docQuery = EmployeeDocument::query()
            ->select(['id', 'employee_id', 'title', 'expires_at'])
            ->with('employee:id,full_name')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now()->addDays(30)->toDateString())
            ->orderBy('expires_at')
            ->limit(4);

        if ($isHqView) {
            $docQuery->withoutGlobalScope('branch');
        }

        foreach ($docQuery->get() as $doc) {
            $alerts[] = [
                'name' => $doc->employee->full_name ?? '-',
                'detail' => __('hrppn.dashboard.expiring_doc_label', ['title' => $doc->title]),
                'date' => $doc->expires_at?->format('d M Y') ?? '-',
                'badge' => 'danger',
                'url' => EmploymentResource::getUrl('index'),
            ];
        }

        return array_slice($alerts, 0, 5);
    }

    /**
     * @return list<array{key: string, label: string, count: int, url: string}>
     */
    protected function buildApprovalTiles(bool $isHqView): array
    {
        /** @var list<array{key: string, label: string, resource: class-string, model: class-string<Model>, status: string}> $definitions */
        $definitions = [
            [
                'key' => 'leave',
                'label' => __('hrppn.dashboard.approval_leave'),
                'resource' => LeaveApplicationResource::class,
                'model' => LeaveApplication::class,
                'status' => LeaveStatus::Pending->value,
            ],
            [
                'key' => 'financial',
                'label' => __('hrppn.dashboard.approval_claims'),
                'resource' => ClaimResource::class,
                'model' => Claim::class,
                'status' => ClaimStatus::Pending->value,
            ],
            [
                'key' => 'overtime',
                'label' => __('hrppn.dashboard.approval_overtime'),
                'resource' => OvertimeRequestResource::class,
                'model' => OvertimeRequest::class,
                'status' => OvertimeStatus::Pending->value,
            ],
            [
                'key' => 'payroll',
                'label' => __('hrppn.dashboard.approval_payroll'),
                'resource' => PayrollRunResource::class,
                'model' => PayrollRun::class,
                'status' => PayrollStatus::Computed->value,
            ],
            [
                'key' => 'profile_update',
                'label' => __('hrppn.dashboard.approval_profile'),
                'resource' => ProfileUpdateRequestResource::class,
                'model' => ProfileUpdateRequest::class,
                'status' => ProfileUpdateStatus::Pending->value,
            ],
            [
                'key' => 'tp1',
                'label' => __('hrppn.dashboard.approval_tp1'),
                'resource' => Tp1DeclarationResource::class,
                'model' => Tp1Declaration::class,
                'status' => Tp1Status::Pending->value,
            ],
        ];

        $tiles = [];

        foreach ($definitions as $item) {
            if (! $item['resource']::canViewAny()) {
                continue;
            }

            $query = $item['model']::query()->where('status', $item['status']);
            if ($isHqView) {
                $query->withoutGlobalScope('branch');
            }

            $tiles[] = [
                'key' => $item['key'],
                'label' => $item['label'],
                'count' => $query->count(),
                'url' => $item['resource']::getUrl('index'),
            ];
        }

        return $tiles;
    }
}
