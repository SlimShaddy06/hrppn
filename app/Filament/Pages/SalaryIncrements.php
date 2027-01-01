<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\EmploymentStatus;
use App\Enums\PayrollRunType;
use App\Enums\PayrollStatus;
use App\Enums\SalaryChangeReason;
use App\Filament\Resources\Employments\EmploymentResource;
use App\Models\Employment;
use App\Models\PayrollRun;
use App\Models\SalaryHistory;
use App\Models\User;
use App\Services\Payroll\PayrollBulkIncrementService;
use App\Services\Payroll\PayrollRunnerService;
use App\Support\BranchContext;
use App\Support\MoneyHelper;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

class SalaryIncrements extends Page
{
    protected string $view = 'filament.pages.salary-increments';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-trending-up';

    protected static ?int $navigationSort = 24;

    protected Width|string|null $maxContentWidth = Width::Full;

    public string $search = '';

    public string $departmentFilter = '';

    public string $monthFilter = '';

    public string $reason = SalaryChangeReason::AnnualIncrement->value;

    public string $effectiveDate = '';

    public string $uniformInput = '';

    public bool $generateArrears = true;

    public string $notes = '';

    /**
     * Raw increment input keyed by Employment ID (e.g. "150" or "5%").
     *
     * @var array<int, string>
     */
    public array $inputs = [];

    /**
     * Selected employment IDs to apply when confirming.
     *
     * @var array<int, bool>
     */
    public array $selected = [];

    public bool $showConfirmModal = false;

    public bool $showHistoryModal = false;

    public ?int $historyEmploymentId = null;

    public string $historyStaffLabel = '';

    public static function getNavigationLabel(): string
    {
        return __('hrppn.salary_increments.nav_label');
    }

    public function getTitle(): string|Htmlable
    {
        return __('hrppn.salary_increments.title');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('hrppn.nav.groups.payroll');
    }

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();

        return $user !== null && $user->can('ViewAny:PayrollRun');
    }

    public function mount(): void
    {
        $this->effectiveDate = CarbonImmutable::now('Asia/Kuala_Lumpur')->startOfMonth()->toDateString();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $rows = $this->loadStaffRows();
        $departments = [];
        $monthCounts = array_fill(1, 12, 0);
        $effectiveMonth = $this->getEffectiveMonth();
        $dueCount = 0;

        foreach ($rows as $row) {
            if ($row['department_name'] !== '-') {
                $departments[$row['department_name']] = $row['department_name'];
            }
            if ($row['appointment_month'] !== null) {
                $monthCounts[$row['appointment_month']]++;
                if ($row['appointment_month'] === $effectiveMonth) {
                    $dueCount++;
                }
            }
        }
        ksort($departments);

        $needle = mb_strtolower(trim($this->search));
        $filtered = array_values(array_filter($rows, function (array $row) use ($needle, $effectiveMonth): bool {
            if ($this->departmentFilter !== '' && $row['department_name'] !== $this->departmentFilter) {
                return false;
            }
            if ($this->monthFilter === 'due') {
                if ($row['appointment_month'] !== $effectiveMonth) {
                    return false;
                }
            } elseif ($this->monthFilter !== '' && is_numeric($this->monthFilter)) {
                if ($row['appointment_month'] !== (int) $this->monthFilter) {
                    return false;
                }
            }
            if ($needle !== '') {
                $haystack = mb_strtolower($row['staff_no'].' '.$row['employee_name'].' '.$row['department_name']);
                if (! str_contains($haystack, $needle)) {
                    return false;
                }
            }

            return true;
        }));

        $preview = $this->buildPreviewSummary($rows);

        return [
            'rows' => $filtered,
            'departments' => $departments,
            'monthCounts' => $monthCounts,
            'monthOptions' => $this->getMonthOptions(),
            'effectiveMonth' => $effectiveMonth,
            'effectiveMonthLabel' => $this->getMonthOptions()[$effectiveMonth] ?? '',
            'dueCount' => $dueCount,
            'preview' => $preview,
            'reasonOptions' => SalaryChangeReason::options(),
        ];
    }

    protected function getEffectiveMonth(): int
    {
        try {
            return (int) CarbonImmutable::parse($this->effectiveDate ?: now()->toDateString())->month;
        } catch (\Throwable) {
            return (int) CarbonImmutable::now('Asia/Kuala_Lumpur')->month;
        }
    }

    /**
     * @return array<int, string>
     */
    protected function getMonthOptions(): array
    {
        $options = [];
        for ($m = 1; $m <= 12; $m++) {
            $options[$m] = CarbonImmutable::createFromDate(2026, $m, 1)
                ->locale(app()->getLocale())
                ->translatedFormat('F');
        }

        return $options;
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function loadStaffRows(): array
    {
        $branchId = app(BranchContext::class)->id();

        $query = Employment::query()
            ->with(['employee', 'department', 'position'])
            ->where('is_archived', false)
            ->where('status', EmploymentStatus::Active->value)
            ->orderBy('staff_no');

        $employments = $query->get();

        $historyStats = SalaryHistory::query()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->orderByDesc('effective_date')
            ->orderByDesc('id')
            ->get(['employment_id', 'old_amount_sen', 'new_amount_sen', 'effective_date'])
            ->groupBy('employment_id');

        $monthLabels = $this->getMonthOptions();
        $effectiveMonth = $this->getEffectiveMonth();
        $rows = [];
        foreach ($employments as $emp) {
            $hist = $historyStats->get($emp->getKey(), collect());
            /** @var SalaryHistory|null $latest */
            $latest = $hist->first();
            $joinedAt = $emp->joined_at;
            $apptMonth = $joinedAt !== null ? (int) $joinedAt->month : null;

            $rows[] = [
                'employment_id' => (int) $emp->getKey(),
                'staff_no' => $emp->staff_no,
                'employee_name' => $emp->employee->full_name,
                'department_name' => $emp->department?->localized_name ?? '-',
                'position_name' => $emp->position?->localized_name ?? '-',
                'joined_at_display' => $joinedAt?->format('d/m/Y') ?? '—',
                'appointment_month' => $apptMonth,
                'appointment_month_label' => $apptMonth !== null ? ($monthLabels[$apptMonth] ?? '—') : '—',
                'is_due_this_month' => $apptMonth !== null && $apptMonth === $effectiveMonth,
                'current_basic_sen' => (int) $emp->current_basic_salary_sen,
                'history_count' => $hist->count(),
                'last_increment_date' => $latest?->effective_date?->format('d/m/Y'),
                'last_increment_diff_sen' => $latest !== null ? ((int) $latest->new_amount_sen - (int) $latest->old_amount_sen) : null,
            ];
        }

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $allRows
     * @return array{
     *     count: int,
     *     old_total_sen: int,
     *     increment_total_sen: int,
     *     new_total_sen: int,
     *     items: list<array{employment_id: int, staff_no: string, employee_name: string, mode: string, value: float, old_sen: int, diff_sen: int, new_sen: int, display_input: string}>
     * }
     */
    protected function buildPreviewSummary(array $allRows): array
    {
        $rowsById = collect($allRows)->keyBy('employment_id');
        $items = [];
        $oldTotal = 0;
        $incTotal = 0;
        $newTotal = 0;

        foreach ($this->inputs as $empId => $raw) {
            $empId = (int) $empId;
            if (! ($this->selected[$empId] ?? true)) {
                continue;
            }

            $parsed = $this->parseIncrementInput((string) $raw);
            if ($parsed === null) {
                continue;
            }

            $row = $rowsById->get($empId);
            if ($row === null) {
                continue;
            }

            $oldSen = (int) $row['current_basic_sen'];
            $diffSen = $parsed['mode'] === 'percent'
                ? (int) round(($oldSen * ($parsed['value'] * 100)) / 10000)
                : MoneyHelper::toCents($parsed['value']);

            if ($diffSen <= 0) {
                continue;
            }

            $newSen = $oldSen + $diffSen;
            $oldTotal += $oldSen;
            $incTotal += $diffSen;
            $newTotal += $newSen;

            $items[] = [
                'employment_id' => $empId,
                'staff_no' => $row['staff_no'],
                'employee_name' => $row['employee_name'],
                'mode' => $parsed['mode'],
                'value' => $parsed['value'],
                'old_sen' => $oldSen,
                'diff_sen' => $diffSen,
                'new_sen' => $newSen,
                'display_input' => $parsed['mode'] === 'percent'
                    ? $parsed['value'].'%'
                    : MoneyHelper::formatCents($diffSen),
                'appointment_month_label' => $row['appointment_month_label'],
                'is_due_this_month' => (bool) $row['is_due_this_month'],
            ];
        }

        return [
            'count' => count($items),
            'old_total_sen' => $oldTotal,
            'increment_total_sen' => $incTotal,
            'new_total_sen' => $newTotal,
            'items' => $items,
            'off_cycle_items' => array_values(array_filter($items, fn (array $item): bool => ! $item['is_due_this_month'])),
        ];
    }

    /**
     * @return array{mode: 'fixed_rm'|'percent', value: float}|null
     */
    protected function parseIncrementInput(string $raw): ?array
    {
        $normalized = str_replace([',', 'RM', 'rm', ' ', '+'], '', trim($raw));
        if ($normalized === '') {
            return null;
        }

        $isPercent = str_ends_with($normalized, '%');
        $numStr = rtrim($normalized, '%');

        if (! is_numeric($numStr) || (float) $numStr <= 0) {
            return null;
        }

        return [
            'mode' => $isPercent ? 'percent' : 'fixed_rm',
            'value' => (float) $numStr,
        ];
    }

    public function applyUniformToShown(): void
    {
        $parsed = $this->parseIncrementInput($this->uniformInput);
        if ($parsed === null) {
            Notification::make()
                ->title(__('hrppn.salary_increments.notices.invalid_input'))
                ->warning()
                ->send();

            return;
        }

        $rows = $this->getViewData()['rows'];
        $clean = trim($this->uniformInput);
        foreach ($rows as $row) {
            $empId = (int) $row['employment_id'];
            $this->inputs[$empId] = $clean;
            $this->selected[$empId] = true;
        }

        Notification::make()
            ->title(__('hrppn.salary_increments.notices.uniform_applied', ['count' => count($rows), 'value' => $clean]))
            ->info()
            ->send();
    }

    public function clearAllInputs(): void
    {
        $this->inputs = [];
        $this->selected = [];
        $this->uniformInput = '';
    }

    public function openConfirmModal(): void
    {
        $preview = $this->buildPreviewSummary($this->loadStaffRows());
        if ($preview['count'] === 0) {
            Notification::make()
                ->title(__('hrppn.salary_increments.notices.nothing_to_save'))
                ->warning()
                ->send();

            return;
        }

        $this->showConfirmModal = true;
    }

    public function closeConfirmModal(): void
    {
        $this->showConfirmModal = false;
    }

    public function saveIncrements(): void
    {
        $this->validate([
            'reason' => ['required', 'string'],
            'effectiveDate' => ['required', 'date'],
        ]);

        $preview = $this->buildPreviewSummary($this->loadStaffRows());
        if ($preview['count'] === 0) {
            $this->showConfirmModal = false;

            return;
        }

        $branchId = app(BranchContext::class)->id();
        $effCarbon = CarbonImmutable::parse($this->effectiveDate);

        // Find unlocked regular run for the current/latest open month to optionally record arrears & refresh
        $targetRun = PayrollRun::query()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->where('run_type', PayrollRunType::Regular->value)
            ->whereIn('status', [PayrollStatus::Draft->value, PayrollStatus::Computed->value])
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->first();

        $entries = array_map(fn (array $item): array => [
            'employment_id' => $item['employment_id'],
            'mode' => $item['mode'],
            'value' => $item['value'],
            'reason' => $this->reason,
            'effective_date' => $effCarbon->toDateString(),
            'generate_arrears' => $this->generateArrears && $targetRun !== null,
            'notes' => trim($this->notes) !== '' ? trim($this->notes) : null,
        ], $preview['items']);

        $result = app(PayrollBulkIncrementService::class)->apply($entries, $targetRun);

        // Refresh only the affected staff in the open run so unrelated ticks stay intact
        if ($targetRun !== null && ! $targetRun->isLocked() && $targetRun->status !== PayrollStatus::Draft) {
            $runner = app(PayrollRunnerService::class);
            $actorId = Auth::id() ? (int) Auth::id() : null;
            foreach ($preview['items'] as $item) {
                $runner->computeSingleEmployee($targetRun, $item['employment_id'], $actorId);
            }
        }

        $this->inputs = [];
        $this->selected = [];
        $this->uniformInput = '';
        $this->notes = '';
        $this->showConfirmModal = false;

        Notification::make()
            ->title(__('hrppn.salary_increments.notices.saved', [
                'count' => $result['updated'],
                'total' => MoneyHelper::formatCents($preview['increment_total_sen']),
            ]))
            ->success()
            ->send();
    }

    public function openHistoryModal(int $employmentId): void
    {
        /** @var Employment|null $emp */
        $emp = Employment::query()->with('employee')->find($employmentId);
        if ($emp === null) {
            return;
        }

        $this->historyEmploymentId = (int) $emp->getKey();
        $this->historyStaffLabel = "{$emp->staff_no} — {$emp->employee->full_name}";
        $this->showHistoryModal = true;
    }

    public function closeHistoryModal(): void
    {
        $this->showHistoryModal = false;
        $this->historyEmploymentId = null;
    }

    /**
     * @return Collection<int, SalaryHistory>
     */
    public function getHistoryModalEntries(): Collection
    {
        if ($this->historyEmploymentId === null) {
            return collect();
        }

        return SalaryHistory::query()
            ->with('creator')
            ->where('employment_id', $this->historyEmploymentId)
            ->orderByDesc('effective_date')
            ->orderByDesc('id')
            ->get();
    }

    public function getStaffProfileUrl(int $employmentId): string
    {
        return EmploymentResource::getUrl('view', ['record' => $employmentId]);
    }
}
