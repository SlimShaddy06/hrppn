<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\AttendanceStatus;
use App\Enums\ClaimStatus;
use App\Enums\HalfDayPeriod;
use App\Enums\LeaveStatus;
use App\Enums\OvertimeDayType;
use App\Enums\OvertimeStatus;
use App\Enums\PayrollStatus;
use App\Models\AttendanceLog;
use App\Models\Claim;
use App\Models\ClaimType;
use App\Models\Employee;
use App\Models\Employment;
use App\Models\LeaveApplication;
use App\Models\LeaveType;
use App\Models\OvertimeRequest;
use App\Models\PayrollItem;
use App\Models\User;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

class MyRecord extends Page
{
    protected string $view = 'filament.pages.my-record';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?int $navigationSort = 2;

    public string $activeTab = 'leave';

    public string $paymentSubTab = 'salary_payroll';

    public ?string $draftDateFrom = null;

    public ?string $draftDateTo = null;

    public string $draftType = '';

    public string $draftStatus = '';

    public ?string $appliedDateFrom = null;

    public ?string $appliedDateTo = null;

    public string $appliedType = '';

    public string $appliedStatus = '';

    public string $search = '';

    public static function getNavigationLabel(): string
    {
        return __('hrppn.my_record.nav_label');
    }

    public function getTitle(): string|Htmlable
    {
        return __('hrppn.my_record.title');
    }

    public static function getNavigationGroup(): ?string
    {
        return User::personalNavigationGroup('hrppn.nav.groups.hr');
    }

    /**
     * @return array<string, string>
     */
    public function getBreadcrumbs(): array
    {
        return [
            Dashboard::getUrl() => __('hrppn.my_record.home'),
            '' => __('hrppn.my_record.nav_label'),
        ];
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

    public function mount(): void
    {
        $yearStart = CarbonImmutable::now('Asia/Kuala_Lumpur')->startOfYear()->toDateString();
        $yearEnd = CarbonImmutable::now('Asia/Kuala_Lumpur')->endOfYear()->toDateString();

        $this->draftDateFrom = $yearStart;
        $this->draftDateTo = $yearEnd;
        $this->appliedDateFrom = $yearStart;
        $this->appliedDateTo = $yearEnd;

        $requestedTab = (string) request()->query('tab', '');
        if ($requestedTab !== '') {
            $this->setActiveTab($requestedTab);
        }
    }

    public function setActiveTab(string $tab): void
    {
        if (! in_array($tab, ['leave', 'timeoff', 'expenses', 'overtime', 'attendance', 'payment'], true)) {
            return;
        }

        $this->activeTab = $tab;
        $this->draftType = '';
        $this->draftStatus = '';
        $this->appliedType = '';
        $this->appliedStatus = '';
        $this->search = '';
    }

    public function setPaymentSubTab(string $subTab): void
    {
        if (! in_array($subTab, ['salary_payroll', 'payment_voucher', 'yearly_statement'], true)) {
            return;
        }

        $this->paymentSubTab = $subTab;
        $this->search = '';
    }

    public function applyFilters(): void
    {
        $this->appliedDateFrom = filled($this->draftDateFrom) ? $this->draftDateFrom : null;
        $this->appliedDateTo = filled($this->draftDateTo) ? $this->draftDateTo : null;
        $this->appliedType = $this->draftType;
        $this->appliedStatus = $this->draftStatus;
    }

    public function resetFilters(): void
    {
        $this->draftDateFrom = null;
        $this->draftDateTo = null;
        $this->draftType = '';
        $this->draftStatus = '';
        $this->appliedDateFrom = null;
        $this->appliedDateTo = null;
        $this->appliedType = '';
        $this->appliedStatus = '';
        $this->search = '';
    }

    public function resolveActiveEmployment(): ?Employment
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

    /**
     * @return array<string, string>
     */
    public function primaryTabs(): array
    {
        return [
            'leave' => __('hrppn.my_record.tabs.leave'),
            'timeoff' => __('hrppn.my_record.tabs.timeoff'),
            'expenses' => __('hrppn.my_record.tabs.expenses'),
            'overtime' => __('hrppn.my_record.tabs.overtime'),
            'attendance' => __('hrppn.my_record.tabs.attendance'),
            'payment' => __('hrppn.my_record.tabs.payment'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function paymentSubTabs(): array
    {
        return [
            'salary_payroll' => __('hrppn.my_record.payment_tabs.salary_payroll'),
            'payment_voucher' => __('hrppn.my_record.payment_tabs.payment_voucher'),
            'yearly_statement' => __('hrppn.my_record.payment_tabs.yearly_statement'),
        ];
    }

    /**
     * @return array<int|string, string>
     */
    public function typeFilterOptions(): array
    {
        $employment = $this->resolveActiveEmployment();
        $branchId = $employment->branch_id ?? 0;

        return match ($this->activeTab) {
            'leave' => LeaveType::query()
                ->withoutGlobalScope('branch')
                ->when($branchId > 0, fn (Builder $q): Builder => $q->where('branch_id', $branchId))
                ->orderBy('name_ms')
                ->get()
                ->mapWithKeys(fn (LeaveType $t): array => [(string) $t->getKey() => $t->localized_name])
                ->all(),
            'timeoff' => HalfDayPeriod::options(),
            'expenses' => ClaimType::query()
                ->withoutGlobalScope('branch')
                ->when($branchId > 0, fn (Builder $q): Builder => $q->where('branch_id', $branchId))
                ->orderBy('name_ms')
                ->get()
                ->mapWithKeys(fn (ClaimType $t): array => [(string) $t->getKey() => $t->localized_name])
                ->all(),
            'overtime' => OvertimeDayType::options(),
            default => [],
        };
    }

    /**
     * @return array<string, string>
     */
    public function statusFilterOptions(): array
    {
        return match ($this->activeTab) {
            'leave', 'timeoff' => LeaveStatus::options(),
            'expenses' => ClaimStatus::options(),
            'overtime' => OvertimeStatus::options(),
            'attendance' => AttendanceStatus::options(),
            default => [],
        };
    }

    /**
     * @return Collection<int, LeaveApplication>
     */
    public function getLeaveRecords(): Collection
    {
        $userId = Auth::id() ?? 0;
        $search = trim($this->search);

        return LeaveApplication::query()
            ->withoutGlobalScope('branch')
            ->with(['leaveType', 'reviewer'])
            ->whereHas('employee', fn (Builder $query): Builder => $query->where('user_id', $userId))
            ->where('is_half_day', false)
            ->when(filled($this->appliedDateFrom), fn (Builder $q): Builder => $q->whereDate('end_date', '>=', (string) $this->appliedDateFrom))
            ->when(filled($this->appliedDateTo), fn (Builder $q): Builder => $q->whereDate('start_date', '<=', (string) $this->appliedDateTo))
            ->when($this->appliedType !== '', fn (Builder $q): Builder => $q->where('leave_type_id', (int) $this->appliedType))
            ->when($this->appliedStatus !== '', fn (Builder $q): Builder => $q->where('status', $this->appliedStatus))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $sub) use ($search): void {
                    $sub->where('reason', 'like', "%{$search}%")
                        ->orWhere('decision_notes', 'like', "%{$search}%")
                        ->orWhereHas('leaveType', fn (Builder $lt): Builder => $lt
                            ->where('name_ms', 'like', "%{$search}%")
                            ->orWhere('name_en', 'like', "%{$search}%"));
                });
            })
            ->latest('start_date')
            ->get();
    }

    /**
     * @return Collection<int, LeaveApplication>
     */
    public function getTimeoffRecords(): Collection
    {
        $userId = Auth::id() ?? 0;
        $search = trim($this->search);

        return LeaveApplication::query()
            ->withoutGlobalScope('branch')
            ->with(['leaveType', 'reviewer'])
            ->whereHas('employee', fn (Builder $query): Builder => $query->where('user_id', $userId))
            ->where('is_half_day', true)
            ->when(filled($this->appliedDateFrom), fn (Builder $q): Builder => $q->whereDate('end_date', '>=', (string) $this->appliedDateFrom))
            ->when(filled($this->appliedDateTo), fn (Builder $q): Builder => $q->whereDate('start_date', '<=', (string) $this->appliedDateTo))
            ->when($this->appliedType !== '', fn (Builder $q): Builder => $q->where('half_day_period', $this->appliedType))
            ->when($this->appliedStatus !== '', fn (Builder $q): Builder => $q->where('status', $this->appliedStatus))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $sub) use ($search): void {
                    $sub->where('reason', 'like', "%{$search}%")
                        ->orWhere('decision_notes', 'like', "%{$search}%")
                        ->orWhereHas('leaveType', fn (Builder $lt): Builder => $lt
                            ->where('name_ms', 'like', "%{$search}%")
                            ->orWhere('name_en', 'like', "%{$search}%"));
                });
            })
            ->latest('start_date')
            ->get();
    }

    /**
     * @return Collection<int, Claim>
     */
    public function getExpenseRecords(): Collection
    {
        $userId = Auth::id() ?? 0;
        $search = trim($this->search);

        return Claim::query()
            ->withoutGlobalScope('branch')
            ->with(['items.claimType', 'reviewer'])
            ->whereHas('employee', fn (Builder $query): Builder => $query->where('user_id', $userId))
            ->when(filled($this->appliedDateFrom), function (Builder $q): void {
                $from = CarbonImmutable::parse((string) $this->appliedDateFrom);
                $q->where(function (Builder $sub) use ($from): void {
                    $sub->where('claim_year', '>', $from->year)
                        ->orWhere(function (Builder $sameYear) use ($from): void {
                            $sameYear->where('claim_year', $from->year)
                                ->where('claim_month', '>=', $from->month);
                        });
                });
            })
            ->when(filled($this->appliedDateTo), function (Builder $q): void {
                $to = CarbonImmutable::parse((string) $this->appliedDateTo);
                $q->where(function (Builder $sub) use ($to): void {
                    $sub->where('claim_year', '<', $to->year)
                        ->orWhere(function (Builder $sameYear) use ($to): void {
                            $sameYear->where('claim_year', $to->year)
                                ->where('claim_month', '<=', $to->month);
                        });
                });
            })
            ->when($this->appliedType !== '', function (Builder $q): void {
                $typeId = (int) $this->appliedType;
                $q->whereHas('items', fn (Builder $itemQ): Builder => $itemQ->where('claim_type_id', $typeId));
            })
            ->when($this->appliedStatus !== '', fn (Builder $q): Builder => $q->where('status', $this->appliedStatus))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $sub) use ($search): void {
                    $sub->where('claim_no', 'like', "%{$search}%")
                        ->orWhere('title', 'like', "%{$search}%")
                        ->orWhere('decision_notes', 'like', "%{$search}%");
                });
            })
            ->latest('id')
            ->get();
    }

    /**
     * @return Collection<int, OvertimeRequest>
     */
    public function getOvertimeRecords(): Collection
    {
        $userId = Auth::id() ?? 0;
        $search = trim($this->search);

        return OvertimeRequest::query()
            ->withoutGlobalScope('branch')
            ->with(['reviewer'])
            ->whereHas('employee', fn (Builder $query): Builder => $query->where('user_id', $userId))
            ->when(filled($this->appliedDateFrom), fn (Builder $q): Builder => $q->whereDate('work_date', '>=', (string) $this->appliedDateFrom))
            ->when(filled($this->appliedDateTo), fn (Builder $q): Builder => $q->whereDate('work_date', '<=', (string) $this->appliedDateTo))
            ->when($this->appliedType !== '', fn (Builder $q): Builder => $q->where('day_type', $this->appliedType))
            ->when($this->appliedStatus !== '', fn (Builder $q): Builder => $q->where('status', $this->appliedStatus))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $sub) use ($search): void {
                    $sub->where('reason', 'like', "%{$search}%")
                        ->orWhere('decision_notes', 'like', "%{$search}%");
                });
            })
            ->latest('work_date')
            ->get();
    }

    /**
     * @return Collection<int, AttendanceLog>
     */
    public function getAttendanceRecords(): Collection
    {
        $userId = Auth::id() ?? 0;
        $search = trim($this->search);

        return AttendanceLog::query()
            ->withoutGlobalScope('branch')
            ->whereHas('employee', fn (Builder $query): Builder => $query->where('user_id', $userId))
            ->when(filled($this->appliedDateFrom), fn (Builder $q): Builder => $q->whereDate('work_date', '>=', (string) $this->appliedDateFrom))
            ->when(filled($this->appliedDateTo), fn (Builder $q): Builder => $q->whereDate('work_date', '<=', (string) $this->appliedDateTo))
            ->when($this->appliedStatus !== '', fn (Builder $q): Builder => $q->where('status', $this->appliedStatus))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $sub) use ($search): void {
                    $sub->where('notes', 'like', "%{$search}%")
                        ->orWhere('source', 'like', "%{$search}%");
                });
            })
            ->latest('work_date')
            ->get();
    }

    /**
     * @return Collection<int, PayrollItem>
     */
    public function getSalaryPayrollRecords(): Collection
    {
        $userId = Auth::id() ?? 0;
        $search = trim($this->search);

        return PayrollItem::query()
            ->withoutGlobalScope('branch')
            ->with(['branch', 'payrollRun'])
            ->whereHas('employee', fn (Builder $query): Builder => $query->where('user_id', $userId))
            ->whereHas('payrollRun', function (Builder $query) use ($search): void {
                $query->whereIn('status', [
                    PayrollStatus::Approved->value,
                    PayrollStatus::Locked->value,
                ]);

                if ($search !== '') {
                    $query->where('period_label', 'like', "%{$search}%");
                }
            })
            ->latest('id')
            ->get();
    }

    /**
     * @return Collection<int, Claim>
     */
    public function getPaymentVoucherRecords(): Collection
    {
        $userId = Auth::id() ?? 0;
        $search = trim($this->search);

        return Claim::query()
            ->withoutGlobalScope('branch')
            ->with(['items.claimType', 'branch'])
            ->whereHas('employee', fn (Builder $query): Builder => $query->where('user_id', $userId))
            ->whereIn('status', [
                ClaimStatus::Approved->value,
                ClaimStatus::Paid->value,
            ])
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $sub) use ($search): void {
                    $sub->where('claim_no', 'like', "%{$search}%")
                        ->orWhere('title', 'like', "%{$search}%");
                });
            })
            ->latest('id')
            ->get();
    }

    /**
     * @return Collection<int, array{
     *     year: int,
     *     employment_id: int,
     *     months_count: int,
     *     gross_sen: int,
     *     epf_employee_sen: int,
     *     socso_eis_sen: int,
     *     pcb_zakat_sen: int,
     *     net_sen: int
     * }>
     */
    public function getYearlyStatements(): Collection
    {
        $search = trim($this->search);
        $items = $this->getSalaryPayrollRecords();

        /** @var Collection<int, Collection<int, PayrollItem>> $grouped */
        $grouped = $items->groupBy(fn (PayrollItem $item): int => (int) $item->payrollRun->year);

        return $grouped
            ->sortKeysDesc()
            ->filter(fn (Collection $rows, int $year): bool => $search === '' || str_contains((string) $year, $search))
            ->map(function (Collection $rows, int $year): array {
                /** @var PayrollItem $first */
                $first = $rows->first();

                return [
                    'year' => $year,
                    'employment_id' => (int) $first->employment_id,
                    'months_count' => $rows->count(),
                    'gross_sen' => (int) $rows->sum('gross_salary_sen'),
                    'epf_employee_sen' => (int) $rows->sum('epf_employee_sen'),
                    'socso_eis_sen' => (int) ($rows->sum('socso_employee_sen') + $rows->sum('eis_employee_sen')),
                    'pcb_zakat_sen' => (int) ($rows->sum('pcb_sen') + $rows->sum('zakat_sen')),
                    'net_sen' => (int) $rows->sum('net_salary_sen'),
                ];
            })
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $records = match ($this->activeTab) {
            'leave' => $this->getLeaveRecords(),
            'timeoff' => $this->getTimeoffRecords(),
            'expenses' => $this->getExpenseRecords(),
            'overtime' => $this->getOvertimeRecords(),
            'attendance' => $this->getAttendanceRecords(),
            'payment' => match ($this->paymentSubTab) {
                'payment_voucher' => $this->getPaymentVoucherRecords(),
                'yearly_statement' => $this->getYearlyStatements(),
                default => $this->getSalaryPayrollRecords(),
            },
            default => collect(),
        };

        return [
            'employment' => $this->resolveActiveEmployment(),
            'primaryTabs' => $this->primaryTabs(),
            'paymentSubTabs' => $this->paymentSubTabs(),
            'typeOptions' => $this->typeFilterOptions(),
            'statusOptions' => $this->statusFilterOptions(),
            'records' => $records,
        ];
    }
}
