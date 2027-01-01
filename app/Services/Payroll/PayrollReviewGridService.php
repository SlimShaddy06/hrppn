<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Enums\EmploymentStatus;
use App\Enums\PayrollLineType;
use App\Enums\PayrollRunType;
use App\Enums\PayrollStatus;
use App\Models\Employment;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\PayrollRunOverride;
use App\Models\SalaryHistory;
use App\Support\BranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class PayrollReviewGridService
{
    public const STATUTORY_DEDUCTION_CODES = ['EPF_EE', 'SOCSO_EE', 'EIS_EE', 'PCB', 'ZAKAT'];

    public function __construct(
        protected PayrollPreflightService $preflightService,
    ) {}

    /**
     * Load all payroll items for a run with required relations in a single eager-loaded query.
     *
     * @return Collection<int, PayrollItem>
     */
    public function loadRunItems(PayrollRun $run): Collection
    {
        return app(BranchContext::class)->withoutTenancy(function () use ($run): Collection {
            return PayrollItem::query()
                ->withoutGlobalScope('branch')
                ->where('payroll_run_id', $run->getKey())
                ->with(['lines', 'reviewer', 'employment.employee', 'employment.department'])
                ->orderBy('staff_no')
                ->get();
        });
    }

    /**
     * Build the Excel-style review matrix for a payroll run.
     *
     * @param  Collection<int, PayrollItem>|null  $preloadedItems
     * @return array{
     *     earning_columns: list<array{code: string, label: string}>,
     *     deduction_columns: list<array{code: string, label: string}>,
     *     rows: list<array<string, mixed>>,
     *     all_rows_count: int,
     *     reviewed_count: int,
     *     remaining_count: int,
     *     progress_percent: int,
     *     reviewed_totals: array<string, mixed>,
     *     grand_totals: array<string, mixed>,
     *     remaining_totals: array<string, mixed>,
     *     previous_run: PayrollRun|null,
     *     departments: array<string, string>
     * }
     */
    public function buildGrid(
        PayrollRun $run,
        ?string $search = null,
        ?string $departmentName = null,
        string $statusFilter = 'all',
        ?Collection $preloadedItems = null,
    ): array {
        return app(BranchContext::class)->withoutTenancy(function () use ($run, $search, $departmentName, $statusFilter, $preloadedItems): array {
            $periodStart = CarbonImmutable::create($run->year, $run->month, 1)->startOfMonth();
            $periodEnd = $periodStart->endOfMonth();
            $isEn = app()->getLocale() === 'en';

            /** @var Collection<int, PayrollItem> $items */
            $items = $preloadedItems ?? $this->loadRunItems($run);

            $previousRun = $this->findPreviousRegularRun($run);
            $previousBasicByEmp = [];
            if ($previousRun !== null) {
                /** @var PayrollItem $prev */
                foreach (PayrollItem::query()
                    ->withoutGlobalScope('branch')
                    ->where('payroll_run_id', $previousRun->getKey())
                    ->get(['employment_id', 'basic_salary_sen']) as $prev) {
                    $previousBasicByEmp[$prev->employment_id] = (int) $prev->basic_salary_sen;
                }
            }

            /** @var Collection<int, Collection<int, SalaryHistory>> $historiesByEmp */
            $historiesByEmp = SalaryHistory::query()
                ->withoutGlobalScope('branch')
                ->where('branch_id', $run->branch_id)
                ->whereBetween('effective_date', [$periodStart->toDateString(), $periodEnd->toDateString()])
                ->orderBy('effective_date')
                ->orderBy('id')
                ->get()
                ->groupBy('employment_id');

            /** @var array<int, int> $historyCountsByEmp */
            $historyCountsByEmp = SalaryHistory::query()
                ->withoutGlobalScope('branch')
                ->where('branch_id', $run->branch_id)
                ->toBase()
                ->selectRaw('employment_id, COUNT(*) as cnt')
                ->groupBy('employment_id')
                ->pluck('cnt', 'employment_id')
                ->map(fn ($cnt): int => (int) $cnt)
                ->all();

            // Discover dynamic earning (excluding BASIC) & non-statutory deduction columns across all items
            $earningColsMap = [];
            $deductionColsMap = [];
            $departments = [];

            foreach ($items as $item) {
                if (filled($item->department_name)) {
                    $departments[$item->department_name] = $item->department_name;
                }

                foreach ($item->lines as $line) {
                    $code = strtoupper((string) $line->code);
                    $label = $isEn ? $line->label_en : $line->label_ms;
                    if ($line->type === PayrollLineType::Earning && $code !== 'BASIC') {
                        if (! isset($earningColsMap[$code])) {
                            $earningColsMap[$code] = $this->shortColumnLabel($code, $label, $isEn);
                        }
                    } elseif ($line->type === PayrollLineType::Deduction && ! in_array($code, self::STATUTORY_DEDUCTION_CODES, true)) {
                        if (! isset($deductionColsMap[$code])) {
                            $deductionColsMap[$code] = $this->shortColumnLabel($code, $label, $isEn);
                        }
                    }
                }
            }

            ksort($departments);

            // Order earning columns: fixed allowances first, then OT, TUNGGAKAN, BONUS, CLAIM, others
            $earningPriority = ['OVERTIME' => 10, 'TUNGGAKAN' => 20, 'BONUS' => 30, 'CLAIM' => 40];
            $earningColumns = $this->sortColumns($earningColsMap, $earningPriority);

            // Order deduction columns: UNPAID_LEAVE first, then others
            $deductionPriority = ['UNPAID_LEAVE' => 10];
            $deductionColumns = $this->sortColumns($deductionColsMap, $deductionPriority);

            $allRows = [];
            $grandTotals = $this->emptyTotals($earningColumns, $deductionColumns);
            $reviewedTotals = $this->emptyTotals($earningColumns, $deductionColumns);
            $remainingTotals = $this->emptyTotals($earningColumns, $deductionColumns);
            $reviewedCount = 0;

            foreach ($items as $item) {
                $emp = $item->employment;
                $empHistories = $historiesByEmp->get($item->employment_id, collect());

                $newBasicSen = (int) $item->basic_salary_sen;
                $oldBasicSen = $newBasicSen;
                $incrementReasons = [];

                if ($empHistories->isNotEmpty()) {
                    /** @var SalaryHistory $firstChange */
                    $firstChange = $empHistories->first();
                    $oldBasicSen = (int) $firstChange->old_amount_sen;
                    foreach ($empHistories as $h) {
                        $incrementReasons[] = $h->reason->getLabel();
                    }
                    $incrementReasons = array_values(array_unique($incrementReasons));
                } elseif (array_key_exists($item->employment_id, $previousBasicByEmp)) {
                    $oldBasicSen = $previousBasicByEmp[$item->employment_id];
                }

                $incrementSen = $newBasicSen - $oldBasicSen;
                $incrementPct = $oldBasicSen > 0 && $incrementSen !== 0
                    ? round(($incrementSen / $oldBasicSen) * 100, 1)
                    : null;

                $earningsByCode = [];
                $deductionsByCode = [];
                foreach ($item->lines as $line) {
                    $code = strtoupper((string) $line->code);
                    if ($line->type === PayrollLineType::Earning && $code !== 'BASIC') {
                        $earningsByCode[$code] = ($earningsByCode[$code] ?? 0) + (int) $line->amount_sen;
                    } elseif ($line->type === PayrollLineType::Deduction && ! in_array($code, self::STATUTORY_DEDUCTION_CODES, true)) {
                        $deductionsByCode[$code] = ($deductionsByCode[$code] ?? 0) + (int) $line->amount_sen;
                    }
                }

                $empStatus = $emp?->status ?? EmploymentStatus::Active;
                $isArchived = (bool) ($emp?->is_archived ?? false);
                $terminatedAt = $emp?->terminated_at;
                $isLeft = $isArchived || in_array($empStatus, [EmploymentStatus::Terminated, EmploymentStatus::Transferred], true);
                $isProfileWarning = $isLeft || in_array($empStatus, [EmploymentStatus::UnpaidLeave, EmploymentStatus::Suspended], true);
                $isZeroNet = $item->gross_salary_sen > 0 && $item->total_deductions_sen >= $item->gross_salary_sen;
                $totalExtraEarningsSen = (int) $item->total_allowances_sen + (int) $item->overtime_sen;

                $row = [
                    'item_id' => $item->getKey(),
                    'employment_id' => $item->employment_id,
                    'staff_no' => $item->staff_no,
                    'employee_name' => $item->employee_name,
                    'department_name' => $item->department_name ?? '-',
                    'position_name' => $item->position_name ?? '-',
                    'status_label' => $isArchived ? ($isEn ? 'Archived' : 'Diarkib') : $empStatus->getLabel(),
                    'status_color' => $isArchived ? 'danger' : $empStatus->color(),
                    'terminated_at' => $terminatedAt?->format('d/m/Y'),
                    'termination_reason' => $emp?->termination_reason?->getLabel(),
                    'is_left' => $isLeft,
                    'is_profile_warning' => $isProfileWarning,
                    'is_prorated' => $item->prorate_ratio < 1.0,
                    'prorate_ratio' => $item->prorate_ratio,
                    'has_min_wage_warning' => (bool) $item->has_minimum_wage_warning,
                    'is_zero_net' => $isZeroNet,
                    'old_basic_sen' => $oldBasicSen,
                    'increment_sen' => $incrementSen,
                    'increment_pct' => $incrementPct,
                    'increment_reasons' => $incrementReasons,
                    'history_count' => $historyCountsByEmp[$item->employment_id] ?? 0,
                    'new_basic_sen' => $newBasicSen,
                    'earnings' => $earningsByCode,
                    'total_allowances_all_sen' => $totalExtraEarningsSen,
                    'gross_salary_sen' => (int) $item->gross_salary_sen,
                    'epf_employee_sen' => (int) $item->epf_employee_sen,
                    'socso_employee_sen' => (int) $item->socso_employee_sen,
                    'eis_employee_sen' => (int) $item->eis_employee_sen,
                    'pcb_sen' => (int) $item->pcb_sen,
                    'zakat_sen' => (int) $item->zakat_sen,
                    'deductions' => $deductionsByCode,
                    'total_deductions_sen' => (int) $item->total_deductions_sen,
                    'net_salary_sen' => (int) $item->net_salary_sen,
                    'total_employer_cost_sen' => (int) $item->total_employer_cost_sen,
                    'epf_employer_sen' => (int) $item->epf_employer_sen,
                    'socso_employer_sen' => (int) $item->socso_employer_sen,
                    'eis_employer_sen' => (int) $item->eis_employer_sen,
                    'is_reviewed' => (bool) $item->is_reviewed,
                    'reviewer_name' => $item->reviewer?->name,
                    'reviewed_at' => $item->reviewed_at?->format('d/m H:i'),
                    'review_note' => $item->review_note,
                    'has_any_warning' => $isProfileWarning || $item->has_minimum_wage_warning || $isZeroNet,
                ];

                $this->accumulateTotals($grandTotals, $row, $earningColumns, $deductionColumns);
                if ($row['is_reviewed']) {
                    $reviewedCount++;
                    $this->accumulateTotals($reviewedTotals, $row, $earningColumns, $deductionColumns);
                } else {
                    $this->accumulateTotals($remainingTotals, $row, $earningColumns, $deductionColumns);
                }

                $allRows[] = $row;
            }

            $allCount = count($allRows);
            $remainingCount = $allCount - $reviewedCount;
            $progressPercent = $allCount > 0 ? (int) round(($reviewedCount / $allCount) * 100) : 0;

            // Apply UI filters only to displayed rows while keeping totals accurate across the whole run
            $needle = $search !== null ? mb_strtolower(trim($search)) : '';
            $filteredRows = array_values(array_filter($allRows, function (array $row) use ($needle, $departmentName, $statusFilter): bool {
                if ($needle !== '') {
                    $haystack = mb_strtolower($row['staff_no'].' '.$row['employee_name'].' '.$row['department_name']);
                    if (! str_contains($haystack, $needle)) {
                        return false;
                    }
                }

                if ($departmentName !== null && $departmentName !== '' && $row['department_name'] !== $departmentName) {
                    return false;
                }

                return match ($statusFilter) {
                    'unreviewed' => ! $row['is_reviewed'],
                    'reviewed' => $row['is_reviewed'],
                    'increment' => $row['increment_sen'] !== 0,
                    'warnings' => $row['has_any_warning'],
                    'left' => $row['is_left'],
                    default => true,
                };
            }));

            return [
                'earning_columns' => $earningColumns,
                'deduction_columns' => $deductionColumns,
                'rows' => $filteredRows,
                'all_rows_count' => $allCount,
                'reviewed_count' => $reviewedCount,
                'remaining_count' => $remainingCount,
                'progress_percent' => $progressPercent,
                'reviewed_totals' => $reviewedTotals,
                'grand_totals' => $grandTotals,
                'remaining_totals' => $remainingTotals,
                'previous_run' => $previousRun,
                'departments' => $departments,
            ];
        });
    }

    /**
     * Detect every item an admin could overlook before approving/finalizing.
     *
     * @param  Collection<int, PayrollItem>|null  $preloadedItems
     * @param  array<string, int>|null  $preloadedPreflight
     * @return array{
     *     unreviewed_items: list<array{item_id: int, staff_no: string, employee_name: string}>,
     *     terminated_in_run: list<array{employment_id: int, staff_no: string, employee_name: string, status_label: string, terminated_at: string|null, is_reviewed: bool}>,
     *     missing_active_staff: list<array{employment_id: int, staff_no: string, employee_name: string, department_name: string}>,
     *     zero_net_items: list<array{staff_no: string, employee_name: string, gross_sen: int, deductions_sen: int}>,
     *     min_wage_items: list<array{staff_no: string, employee_name: string, basic_sen: int, min_wage_sen: int}>,
     *     preflight: array<string, int>,
     *     has_blocking: bool,
     *     has_warnings: bool,
     *     warning_count: int
     * }
     */
    public function detectOverlookedIssues(
        PayrollRun $run,
        ?Collection $preloadedItems = null,
        ?array $preloadedPreflight = null,
    ): array {
        return app(BranchContext::class)->withoutTenancy(function () use ($run, $preloadedItems, $preloadedPreflight): array {
            $periodStart = CarbonImmutable::create($run->year, $run->month, 1)->startOfMonth();
            $periodEnd = $periodStart->endOfMonth();
            $isEn = app()->getLocale() === 'en';

            /** @var Collection<int, PayrollItem> $items */
            $items = $preloadedItems ?? PayrollItem::query()
                ->withoutGlobalScope('branch')
                ->where('payroll_run_id', $run->getKey())
                ->with('employment')
                ->orderBy('staff_no')
                ->get();

            $unreviewed = [];
            $terminatedInRun = [];
            $zeroNet = [];
            $minWage = [];
            $presentEmpIds = [];

            foreach ($items as $item) {
                $presentEmpIds[] = $item->employment_id;

                if (! $item->is_reviewed) {
                    $unreviewed[] = [
                        'item_id' => $item->getKey(),
                        'staff_no' => $item->staff_no,
                        'employee_name' => $item->employee_name,
                    ];
                }

                $emp = $item->employment;
                if ($emp !== null) {
                    $isArchived = (bool) $emp->is_archived;
                    $isNonActive = $isArchived || $emp->status !== EmploymentStatus::Active;
                    if ($isNonActive) {
                        $terminatedInRun[] = [
                            'employment_id' => $emp->getKey(),
                            'staff_no' => $item->staff_no,
                            'employee_name' => $item->employee_name,
                            'status_label' => $isArchived ? ($isEn ? 'Archived' : 'Diarkib') : $emp->status->getLabel(),
                            'terminated_at' => $emp->terminated_at?->format('d/m/Y'),
                            'is_reviewed' => (bool) $item->is_reviewed,
                        ];
                    }
                }

                if ($item->gross_salary_sen > 0 && $item->total_deductions_sen >= $item->gross_salary_sen) {
                    $zeroNet[] = [
                        'staff_no' => $item->staff_no,
                        'employee_name' => $item->employee_name,
                        'gross_sen' => (int) $item->gross_salary_sen,
                        'deductions_sen' => (int) $item->total_deductions_sen,
                    ];
                }

                if ($item->has_minimum_wage_warning) {
                    $minWage[] = [
                        'staff_no' => $item->staff_no,
                        'employee_name' => $item->employee_name,
                        'basic_sen' => (int) $item->basic_salary_sen,
                        'min_wage_sen' => (int) $item->minimum_wage_sen,
                    ];
                }
            }

            // Detect active staff in this branch missing from a regular run (not explicitly excluded)
            $missingActiveStaff = [];
            if (($run->run_type ?? PayrollRunType::Regular) === PayrollRunType::Regular) {
                $explicitlyExcludedJson = array_values(array_filter(array_map('intval', $run->excluded_employment_ids ?? [])));
                $explicitlyExcludedOverride = PayrollRunOverride::query()
                    ->withoutGlobalScope('branch')
                    ->where('payroll_run_id', $run->getKey())
                    ->where('is_excluded', true)
                    ->pluck('employment_id')
                    ->map(fn ($id): int => (int) $id)
                    ->all();

                $skipIds = array_values(array_unique(array_merge($presentEmpIds, $explicitlyExcludedJson, $explicitlyExcludedOverride)));

                $selectedDeptIds = array_values(array_filter(array_map('intval', $run->selected_department_ids ?? [])));

                $missingQuery = Employment::query()
                    ->withoutGlobalScope('branch')
                    ->with(['employee', 'department'])
                    ->where('branch_id', $run->branch_id)
                    ->where('is_archived', false)
                    ->where('status', EmploymentStatus::Active->value)
                    ->whereDate('joined_at', '<=', $periodEnd->toDateString())
                    ->when($skipIds !== [], fn ($q) => $q->whereNotIn('id', $skipIds))
                    ->when($selectedDeptIds !== [], fn ($q) => $q->whereIn('department_id', $selectedDeptIds))
                    ->orderBy('staff_no');

                foreach ($missingQuery->get() as $emp) {
                    $missingActiveStaff[] = [
                        'employment_id' => $emp->getKey(),
                        'staff_no' => $emp->staff_no,
                        'employee_name' => $emp->employee->full_name,
                        'department_name' => $emp->department?->localized_name ?? '-',
                    ];
                }
            }

            $preflight = $preloadedPreflight ?? $this->preflightService->inspect($run);
            $pendingApprovalsCount = $preflight['pending_ot_count']
                + $preflight['pending_claims_count']
                + $preflight['pending_unpaid_leave_count'];

            $warningCount = count($terminatedInRun)
                + count($missingActiveStaff)
                + count($zeroNet)
                + count($minWage)
                + ($pendingApprovalsCount > 0 ? 1 : 0);

            return [
                'unreviewed_items' => $unreviewed,
                'terminated_in_run' => $terminatedInRun,
                'missing_active_staff' => $missingActiveStaff,
                'zero_net_items' => $zeroNet,
                'min_wage_items' => $minWage,
                'preflight' => $preflight,
                'has_blocking' => $unreviewed !== [] || $items->isEmpty(),
                'has_warnings' => $warningCount > 0,
                'warning_count' => $warningCount,
            ];
        });
    }

    protected function findPreviousRegularRun(PayrollRun $currentRun): ?PayrollRun
    {
        $prevYear = $currentRun->month === 1 ? $currentRun->year - 1 : $currentRun->year;
        $prevMonth = $currentRun->month === 1 ? 12 : $currentRun->month - 1;

        return PayrollRun::query()
            ->withoutGlobalScope('branch')
            ->where('branch_id', $currentRun->branch_id)
            ->where('run_type', PayrollRunType::Regular->value)
            ->where('year', $prevYear)
            ->where('month', $prevMonth)
            ->whereIn('status', [PayrollStatus::Computed->value, PayrollStatus::Approved->value, PayrollStatus::Locked->value])
            ->orderByDesc('id')
            ->first();
    }

    protected function shortColumnLabel(string $code, string $fallbackLabel, bool $isEn): string
    {
        return match ($code) {
            'OVERTIME' => 'OT',
            'TUNGGAKAN' => $isEn ? 'Arrears' : 'Tunggakan',
            'BONUS' => 'Bonus',
            'CLAIM' => $isEn ? 'Claims' : 'Tuntutan',
            'UNPAID_LEAVE' => $isEn ? 'Unpaid Leave' : 'Cuti Tanpa Gaji',
            default => $fallbackLabel !== '' ? $fallbackLabel : $code,
        };
    }

    /**
     * @param  array<string, string>  $map
     * @param  array<string, int>  $priority
     * @return list<array{code: string, label: string}>
     */
    protected function sortColumns(array $map, array $priority): array
    {
        $codes = array_keys($map);
        usort($codes, function (string $a, string $b) use ($priority, $map): int {
            $pa = $priority[$a] ?? 5;
            $pb = $priority[$b] ?? 5;
            if ($pa !== $pb) {
                return $pa <=> $pb;
            }

            return strcmp($map[$a], $map[$b]);
        });

        return array_map(fn (string $code): array => [
            'code' => $code,
            'label' => $map[$code],
        ], $codes);
    }

    /**
     * @param  list<array{code: string, label: string}>  $earningColumns
     * @param  list<array{code: string, label: string}>  $deductionColumns
     * @return array<string, mixed>
     */
    protected function emptyTotals(array $earningColumns, array $deductionColumns): array
    {
        $earnings = [];
        foreach ($earningColumns as $col) {
            $earnings[$col['code']] = 0;
        }
        $deductions = [];
        foreach ($deductionColumns as $col) {
            $deductions[$col['code']] = 0;
        }

        return [
            'count' => 0,
            'old_basic_sen' => 0,
            'increment_sen' => 0,
            'new_basic_sen' => 0,
            'earnings' => $earnings,
            'total_allowances_all_sen' => 0,
            'gross_salary_sen' => 0,
            'epf_employee_sen' => 0,
            'socso_employee_sen' => 0,
            'eis_employee_sen' => 0,
            'pcb_sen' => 0,
            'zakat_sen' => 0,
            'deductions' => $deductions,
            'total_deductions_sen' => 0,
            'net_salary_sen' => 0,
            'total_employer_cost_sen' => 0,
        ];
    }

    /**
     * @param  array<string, mixed>  $totals
     * @param  array<string, mixed>  $row
     * @param  list<array{code: string, label: string}>  $earningColumns
     * @param  list<array{code: string, label: string}>  $deductionColumns
     */
    protected function accumulateTotals(array &$totals, array $row, array $earningColumns, array $deductionColumns): void
    {
        $totals['count']++;
        $totals['old_basic_sen'] += $row['old_basic_sen'];
        $totals['increment_sen'] += $row['increment_sen'];
        $totals['new_basic_sen'] += $row['new_basic_sen'];
        foreach ($earningColumns as $col) {
            $code = $col['code'];
            $totals['earnings'][$code] = ($totals['earnings'][$code] ?? 0) + ($row['earnings'][$code] ?? 0);
        }
        $totals['total_allowances_all_sen'] += $row['total_allowances_all_sen'];
        $totals['gross_salary_sen'] += $row['gross_salary_sen'];
        $totals['epf_employee_sen'] += $row['epf_employee_sen'];
        $totals['socso_employee_sen'] += $row['socso_employee_sen'];
        $totals['eis_employee_sen'] += $row['eis_employee_sen'];
        $totals['pcb_sen'] += $row['pcb_sen'];
        $totals['zakat_sen'] += $row['zakat_sen'];
        foreach ($deductionColumns as $col) {
            $code = $col['code'];
            $totals['deductions'][$code] = ($totals['deductions'][$code] ?? 0) + ($row['deductions'][$code] ?? 0);
        }
        $totals['total_deductions_sen'] += $row['total_deductions_sen'];
        $totals['net_salary_sen'] += $row['net_salary_sen'];
        $totals['total_employer_cost_sen'] += $row['total_employer_cost_sen'];
    }
}
