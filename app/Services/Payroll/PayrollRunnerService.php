<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Enums\CalculationType;
use App\Enums\ClaimStatus;
use App\Enums\EmploymentStatus;
use App\Enums\LeaveStatus;
use App\Enums\OvertimeStatus;
use App\Enums\PayrollLineType;
use App\Enums\PayrollRunType;
use App\Enums\PayrollStatus;
use App\Enums\Tp1Status;
use App\Jobs\ComputePayrollRunJob;
use App\Models\AllowanceType;
use App\Models\Claim;
use App\Models\DeductionType;
use App\Models\EmployeeAllowance;
use App\Models\EmployeeDeduction;
use App\Models\Employment;
use App\Models\LeaveApplication;
use App\Models\OvertimeRequest;
use App\Models\PayrollAdjustment;
use App\Models\PayrollItem;
use App\Models\PayrollItemLine;
use App\Models\PayrollRun;
use App\Models\Tp1Declaration;
use App\Models\User;
use App\Services\Leave\LeaveDayCalculator;
use App\Services\SettingsService;
use App\Support\BranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Batch;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use LogicException;

class PayrollRunnerService
{
    public function __construct(
        protected EpfCalculator $epfCalculator,
        protected SocsoCalculator $socsoCalculator,
        protected EisCalculator $eisCalculator,
        protected PcbCalculator $pcbCalculator,
        protected ProrateCalculator $prorateCalculator,
        protected LeaveDayCalculator $leaveDayCalculator,
        protected SettingsService $settings,
    ) {}

    public function dispatchBatch(PayrollRun $run, ?int $actorId = null): Batch
    {
        if ($run->isLocked()) {
            throw new LogicException(__('hrppn.errors.payroll_locked'));
        }

        $batch = Bus::batch([
            new ComputePayrollRunJob($run->getKey(), $actorId),
        ])
            ->name("Payroll {$run->period_label}")
            ->dispatch();

        $run->update(['batch_id' => $batch->id]);

        return $batch;
    }

    public function compute(PayrollRun $run, ?int $actorId = null): PayrollRun
    {
        if ($run->isLocked()) {
            throw new LogicException(__('hrppn.errors.payroll_locked'));
        }

        $periodStart = CarbonImmutable::create($run->year, $run->month, 1)->startOfMonth();
        $periodEnd = $periodStart->endOfMonth();
        $minimumWageSen = (int) $this->settings->get('payroll', 'minimum_wage_sen', 170000, $run->branch_id);

        return app(BranchContext::class)->withoutTenancy(function () use ($run, $periodStart, $periodEnd, $minimumWageSen, $actorId): PayrollRun {
            return DB::transaction(function () use ($run, $periodStart, $periodEnd, $minimumWageSen, $actorId): PayrollRun {
                $run->items()->delete();

                $runType = $run->run_type ?? PayrollRunType::Regular;
                $employments = $this->resolveTargetEmployments($run, $runType, $periodStart, $periodEnd);

                $totalGross = 0;
                $totalDeductions = 0;
                $totalNet = 0;
                $totalEmployer = 0;

                foreach ($employments as $employment) {
                    $result = $this->computeEmployeeItem($run, $runType, $employment, $periodStart, $periodEnd, $minimumWageSen);
                    if ($result === null) {
                        continue;
                    }

                    $totalGross += $result->gross_salary_sen;
                    $totalDeductions += $result->total_deductions_sen;
                    $totalNet += $result->net_salary_sen;
                    $totalEmployer += $result->total_employer_cost_sen;
                }

                $run->update([
                    'status' => PayrollStatus::Computed,
                    'total_employees' => $run->items()->count(),
                    'total_gross_sen' => $totalGross,
                    'total_deductions_sen' => $totalDeductions,
                    'total_net_sen' => $totalNet,
                    'total_employer_contributions_sen' => $totalEmployer,
                    'computed_at' => now(),
                    'computed_by' => $actorId,
                ]);

                return $run->fresh() ?? $run;
            });
        });
    }

    public function approve(PayrollRun $run, User $approver): PayrollRun
    {
        if ($run->isLocked()) {
            throw new LogicException(__('hrppn.errors.payroll_locked'));
        }

        if ($run->status !== PayrollStatus::Computed) {
            throw new LogicException(__('hrppn.errors.payroll_must_be_computed'));
        }

        $run->update([
            'status' => PayrollStatus::Approved,
            'approved_by' => $approver->getKey(),
            'approved_at' => now(),
        ]);

        return $run->fresh() ?? $run;
    }

    public function lock(PayrollRun $run): PayrollRun
    {
        if ($run->isLocked()) {
            return $run;
        }

        if ($run->status !== PayrollStatus::Approved) {
            throw new LogicException(__('hrppn.errors.payroll_must_be_approved'));
        }

        return app(BranchContext::class)->withoutTenancy(function () use ($run): PayrollRun {
            return DB::transaction(function () use ($run): PayrollRun {
                $this->settleLoanInstallments($run);
                $this->bindOvertimeRequests($run);
                $this->bindApprovedClaims($run);

                $run->update([
                    'status' => PayrollStatus::Locked,
                    'locked_at' => now(),
                ]);

                return $run->fresh() ?? $run;
            });
        });
    }

    /**
     * @return Collection<int, Employment>
     */
    protected function resolveTargetEmployments(
        PayrollRun $run,
        PayrollRunType $runType,
        CarbonImmutable $periodStart,
        CarbonImmutable $periodEnd,
    ): Collection {
        $baseQuery = Employment::query()
            ->withoutGlobalScope('branch')
            ->with([
                'branch',
                'employee.children',
                'department',
                'position',
                'employmentType',
                'allowances.allowanceType',
                'deductions.deductionType',
            ])
            ->where('branch_id', $run->branch_id)
            ->where('is_archived', false)
            ->orderBy('staff_no');

        if (in_array($runType, [PayrollRunType::Bonus, PayrollRunType::Arrears], true)) {
            $employmentIds = PayrollAdjustment::query()
                ->withoutGlobalScope('branch')
                ->where('payroll_run_id', $run->getKey())
                ->pluck('employment_id')
                ->unique()
                ->all();

            return $baseQuery->whereIn('id', $employmentIds)->get();
        }

        if ($runType === PayrollRunType::FinalPay) {
            $adjustmentEmpIds = PayrollAdjustment::query()
                ->withoutGlobalScope('branch')
                ->where('payroll_run_id', $run->getKey())
                ->pluck('employment_id')
                ->all();

            return $baseQuery
                ->where(function ($query) use ($periodStart, $periodEnd, $adjustmentEmpIds): void {
                    $query->whereBetween('terminated_at', [$periodStart->toDateString(), $periodEnd->toDateString()]);
                    if ($adjustmentEmpIds !== []) {
                        $query->orWhereIn('id', $adjustmentEmpIds);
                    }
                })
                ->get();
        }

        // Regular monthly run: active staff joined <= periodEnd, or terminated within periodStart..periodEnd
        return $baseQuery
            ->whereDate('joined_at', '<=', $periodEnd->toDateString())
            ->where(function ($query) use ($periodStart, $periodEnd): void {
                $query->where('status', EmploymentStatus::Active->value)
                    ->orWhere(function ($sub) use ($periodStart, $periodEnd): void {
                        $sub->where('status', EmploymentStatus::Terminated->value)
                            ->whereBetween('terminated_at', [$periodStart->toDateString(), $periodEnd->toDateString()]);
                    });
            })
            ->get();
    }

    protected function computeEmployeeItem(
        PayrollRun $run,
        PayrollRunType $runType,
        Employment $employment,
        CarbonImmutable $periodStart,
        CarbonImmutable $periodEnd,
        int $minimumWageSen,
    ): ?PayrollItem {
        $isRegularOrFinal = in_array($runType, [PayrollRunType::Regular, PayrollRunType::FinalPay], true);

        $basicSen = 0;
        $prorateRatio = 1.0;
        $allowancesSen = 0;
        $overtimeSen = 0;
        $epfWageSen = 0;
        $socsoWageSen = 0;
        $eisWageSen = 0;
        $pcbWageSen = 0;

        /** @var list<array{type: PayrollLineType, code: string, label_ms: string, label_en: string, amount_sen: int}> $lines */
        $lines = [];
        /** @var list<array{type: PayrollLineType, code: string, label_ms: string, label_en: string, amount_sen: int}> $deductionLines */
        $deductionLines = [];

        if ($isRegularOrFinal) {
            $prorate = $this->prorateCalculator->calculate($employment, $periodStart, $periodEnd);
            $basicSen = $prorate['amount_sen'];
            $prorateRatio = $prorate['ratio'];

            $epfWageSen = $basicSen;
            $socsoWageSen = $basicSen;
            $eisWageSen = $basicSen;
            $pcbWageSen = $basicSen;

            $lines[] = [
                'type' => PayrollLineType::Earning,
                'code' => 'BASIC',
                'label_ms' => $prorate['is_prorated']
                    ? "Gaji Pokok (Pro-rata {$prorate['active_units']}/{$prorate['total_units']})"
                    : 'Gaji Pokok',
                'label_en' => $prorate['is_prorated']
                    ? "Basic Salary (Pro-rated {$prorate['active_units']}/{$prorate['total_units']})"
                    : 'Basic Salary',
                'amount_sen' => $basicSen,
            ];

            if ($runType === PayrollRunType::Regular) {
                $allowancesSen = $this->appendAllowances(
                    $employment,
                    $basicSen,
                    $periodStart,
                    $periodEnd,
                    $lines,
                    $epfWageSen,
                    $socsoWageSen,
                    $eisWageSen,
                    $pcbWageSen,
                );

                $allowancesSen += $this->appendApprovedClaims($employment, $run, $lines);
            }

            $overtimeSen = $this->appendOvertime(
                $employment,
                $periodStart,
                $periodEnd,
                $lines,
                $socsoWageSen,
                $eisWageSen,
                $pcbWageSen,
            );
        }

        $otherDeductionsSen = 0;
        $pcbReducibleSen = 0;

        // Apply run-specific PayrollAdjustments (off-cycle earnings/deductions or one-off adjustments)
        $adjustmentsEarnedSen = $this->appendRunAdjustments(
            $run,
            $employment,
            $lines,
            $deductionLines,
            $epfWageSen,
            $socsoWageSen,
            $eisWageSen,
            $pcbWageSen,
            $otherDeductionsSen,
        );
        $allowancesSen += $adjustmentsEarnedSen;

        $grossSen = $basicSen + $allowancesSen + $overtimeSen;
        if ($grossSen <= 0 && $otherDeductionsSen <= 0) {
            return null;
        }

        if ($isRegularOrFinal) {
            $unpaidLeaveSen = $this->calculateUnpaidLeaveDeduction($employment, $basicSen, $periodStart, $periodEnd);
            if ($unpaidLeaveSen['amount_sen'] > 0) {
                $deduct = $unpaidLeaveSen['amount_sen'];
                $epfWageSen = max(0, $epfWageSen - $deduct);
                $socsoWageSen = max(0, $socsoWageSen - $deduct);
                $eisWageSen = max(0, $eisWageSen - $deduct);
                $pcbWageSen = max(0, $pcbWageSen - $deduct);
                $otherDeductionsSen += $deduct;
                $deductionLines[] = [
                    'type' => PayrollLineType::Deduction,
                    'code' => 'UNPAID_LEAVE',
                    'label_ms' => "Potongan Cuti Tanpa Gaji ({$unpaidLeaveSen['days']} hari)",
                    'label_en' => "Unpaid Leave Deduction ({$unpaidLeaveSen['days']} days)",
                    'amount_sen' => $deduct,
                ];
            }
        }

        $epf = $this->epfCalculator->calculate($employment, $epfWageSen, $periodEnd);
        $socso = $this->socsoCalculator->calculate($employment, $socsoWageSen, $periodEnd);
        $eis = $this->eisCalculator->calculate($employment, $eisWageSen, $periodEnd);

        $zakatSen = $runType === PayrollRunType::Regular && $employment->employee->has_zakat
            ? (int) $employment->employee->zakat_amount_sen
            : 0;

        if ($runType === PayrollRunType::Regular) {
            $this->appendRecurringDeductions(
                $employment,
                $basicSen,
                $periodStart,
                $periodEnd,
                $deductionLines,
                $otherDeductionsSen,
                $pcbReducibleSen,
            );
        }

        $tp1ReliefSen = (int) Tp1Declaration::query()
            ->withoutGlobalScope('branch')
            ->where('employment_id', $employment->getKey())
            ->where('year', $run->year)
            ->where('status', Tp1Status::Approved->value)
            ->value('total_relief_sen');

        $pcbSen = $this->pcbCalculator->calculate(
            employment: $employment,
            taxableMonthlySen: max(0, $pcbWageSen - $pcbReducibleSen),
            epfEmployeeMonthlySen: $epf['employee_sen'],
            zakatMonthlySen: $zakatSen,
            tp1AnnualReliefSen: $tp1ReliefSen,
        );

        $this->appendStatutoryLines($lines, $epf, $socso, $eis, $pcbSen, $zakatSen, $deductionLines);

        $empTotalDeductions = $epf['employee_sen'] + $socso['employee_sen'] + $eis['employee_sen'] + $pcbSen + $zakatSen + $otherDeductionsSen;
        $empNetSen = max(0, $grossSen - $empTotalDeductions);
        $empEmployerCost = $epf['employer_sen'] + $socso['employer_sen'] + $eis['employer_sen'];

        $hasMinWageWarning = $runType === PayrollRunType::Regular
            && $minimumWageSen > 0
            && $employment->current_basic_salary_sen < $minimumWageSen;

        /** @var PayrollItem $item */
        $item = PayrollItem::query()->create([
            'branch_id' => $run->branch_id,
            'payroll_run_id' => $run->getKey(),
            'employment_id' => $employment->getKey(),
            'employee_id' => $employment->employee_id,
            'staff_no' => $employment->staff_no,
            'employee_name' => $employment->employee->full_name,
            'ic_no_masked' => $employment->employee->masked_ic,
            'department_name' => $employment->department?->localized_name,
            'position_name' => $employment->position?->localized_name,
            'epf_no' => $employment->employee->epf_no,
            'socso_no' => $employment->employee->socso_no,
            'income_tax_no' => $employment->employee->income_tax_no,
            'bank_name' => $employment->employee->bank_name,
            'bank_account_no_masked' => $employment->employee->masked_bank_account,
            'basic_salary_sen' => $basicSen,
            'prorate_ratio' => $prorateRatio,
            'total_allowances_sen' => $allowancesSen,
            'overtime_sen' => $overtimeSen,
            'gross_salary_sen' => $grossSen,
            'epf_employee_sen' => $epf['employee_sen'],
            'epf_employer_sen' => $epf['employer_sen'],
            'socso_employee_sen' => $socso['employee_sen'],
            'socso_employer_sen' => $socso['employer_sen'],
            'eis_employee_sen' => $eis['employee_sen'],
            'eis_employer_sen' => $eis['employer_sen'],
            'pcb_sen' => $pcbSen,
            'zakat_sen' => $zakatSen,
            'other_deductions_sen' => $otherDeductionsSen,
            'total_deductions_sen' => $empTotalDeductions,
            'net_salary_sen' => $empNetSen,
            'total_employer_cost_sen' => $empEmployerCost,
            'has_minimum_wage_warning' => $hasMinWageWarning,
            'minimum_wage_sen' => $minimumWageSen,
        ]);

        foreach ($lines as $idx => $line) {
            PayrollItemLine::query()->create([
                'payroll_item_id' => $item->getKey(),
                'type' => $line['type']->value,
                'code' => $line['code'],
                'label_ms' => $line['label_ms'],
                'label_en' => $line['label_en'],
                'amount_sen' => $line['amount_sen'],
                'sort_order' => $idx + 1,
            ]);
        }

        return $item;
    }

    /**
     * @param  list<array{type: PayrollLineType, code: string, label_ms: string, label_en: string, amount_sen: int}>  $lines
     */
    protected function appendAllowances(
        Employment $employment,
        int $basicSen,
        CarbonImmutable $periodStart,
        CarbonImmutable $periodEnd,
        array &$lines,
        int &$epfWageSen,
        int &$socsoWageSen,
        int &$eisWageSen,
        int &$pcbWageSen,
    ): int {
        $allowancesSen = 0;

        /** @var EmployeeAllowance $allowance */
        foreach ($employment->allowances as $allowance) {
            if (! $allowance->is_active || $allowance->effective_from->gt($periodEnd)) {
                continue;
            }
            if ($allowance->effective_to !== null && $allowance->effective_to->lt($periodStart)) {
                continue;
            }

            /** @var AllowanceType|null $type */
            $type = $allowance->allowanceType;
            if ($type === null || ! $type->is_active) {
                continue;
            }

            $amountSen = $allowance->amount_sen > 0
                ? $allowance->amount_sen
                : ($type->calculation_type === CalculationType::PercentOfBasic
                    ? (int) round(($basicSen * $type->default_percent_bps) / 10000)
                    : $type->default_amount_sen);

            if ($amountSen <= 0) {
                continue;
            }

            $allowancesSen += $amountSen;
            if ($type->is_epf_applicable) {
                $epfWageSen += $amountSen;
            }
            if ($type->is_socso_applicable) {
                $socsoWageSen += $amountSen;
            }
            if ($type->is_eis_applicable) {
                $eisWageSen += $amountSen;
            }
            if ($type->is_pcb_applicable) {
                $pcbWageSen += $amountSen;
            }

            $lines[] = [
                'type' => PayrollLineType::Earning,
                'code' => $type->code,
                'label_ms' => $type->name_ms,
                'label_en' => $type->name_en,
                'amount_sen' => $amountSen,
            ];
        }

        return $allowancesSen;
    }

    /**
     * @param  list<array{type: PayrollLineType, code: string, label_ms: string, label_en: string, amount_sen: int}>  $lines
     */
    protected function appendOvertime(
        Employment $employment,
        CarbonImmutable $periodStart,
        CarbonImmutable $periodEnd,
        array &$lines,
        int &$socsoWageSen,
        int &$eisWageSen,
        int &$pcbWageSen,
    ): int {
        /** @var Collection<int, OvertimeRequest> $requests */
        $requests = OvertimeRequest::query()
            ->withoutGlobalScope('branch')
            ->where('employment_id', $employment->getKey())
            ->where('status', OvertimeStatus::Approved->value)
            ->whereNull('payroll_run_id')
            ->whereBetween('work_date', [$periodStart->toDateString(), $periodEnd->toDateString()])
            ->get();

        $totalOtSen = (int) $requests->sum('calculated_amount_sen');
        if ($totalOtSen <= 0) {
            return 0;
        }

        $totalHours = round((float) $requests->sum('hours'), 2);

        // Under EPF Act 1991, overtime payments are excluded from EPF wages, but included in SOCSO/EIS/PCB
        $socsoWageSen += $totalOtSen;
        $eisWageSen += $totalOtSen;
        $pcbWageSen += $totalOtSen;

        $lines[] = [
            'type' => PayrollLineType::Earning,
            'code' => 'OVERTIME',
            'label_ms' => "Kerja Lebih Masa ({$totalHours} jam)",
            'label_en' => "Overtime Pay ({$totalHours} hrs)",
            'amount_sen' => $totalOtSen,
        ];

        return $totalOtSen;
    }

    /**
     * @param  list<array{type: PayrollLineType, code: string, label_ms: string, label_en: string, amount_sen: int}>  $lines
     * @param  list<array{type: PayrollLineType, code: string, label_ms: string, label_en: string, amount_sen: int}>  $deductionLines
     */
    protected function appendRunAdjustments(
        PayrollRun $run,
        Employment $employment,
        array &$lines,
        array &$deductionLines,
        int &$epfWageSen,
        int &$socsoWageSen,
        int &$eisWageSen,
        int &$pcbWageSen,
        int &$otherDeductionsSen,
    ): int {
        /** @var list<PayrollAdjustment> $adjustments */
        $adjustments = PayrollAdjustment::query()
            ->withoutGlobalScope('branch')
            ->where('payroll_run_id', $run->getKey())
            ->where('employment_id', $employment->getKey())
            ->get()
            ->all();

        $earnedSen = 0;

        foreach ($adjustments as $adj) {
            if ($adj->amount_sen <= 0) {
                continue;
            }

            if ($adj->type === PayrollLineType::Deduction) {
                $otherDeductionsSen += $adj->amount_sen;
                $deductionLines[] = [
                    'type' => PayrollLineType::Deduction,
                    'code' => $adj->code,
                    'label_ms' => $adj->label_ms,
                    'label_en' => $adj->label_en,
                    'amount_sen' => $adj->amount_sen,
                ];

                continue;
            }

            $earnedSen += $adj->amount_sen;
            if ($adj->is_epf_applicable) {
                $epfWageSen += $adj->amount_sen;
            }
            if ($adj->is_socso_applicable) {
                $socsoWageSen += $adj->amount_sen;
            }
            if ($adj->is_eis_applicable) {
                $eisWageSen += $adj->amount_sen;
            }
            if ($adj->is_pcb_applicable) {
                $pcbWageSen += $adj->amount_sen;
            }

            $lines[] = [
                'type' => PayrollLineType::Earning,
                'code' => $adj->code,
                'label_ms' => $adj->label_ms,
                'label_en' => $adj->label_en,
                'amount_sen' => $adj->amount_sen,
            ];
        }

        return $earnedSen;
    }

    /**
     * @return array{days: float, amount_sen: int}
     */
    protected function calculateUnpaidLeaveDeduction(
        Employment $employment,
        int $basicSen,
        CarbonImmutable $periodStart,
        CarbonImmutable $periodEnd,
    ): array {
        $unpaidDays = 0.0;
        /** @var list<LeaveApplication> $unpaidApps */
        $unpaidApps = LeaveApplication::query()
            ->withoutGlobalScope('branch')
            ->with('leaveType')
            ->where('employment_id', $employment->getKey())
            ->where('status', LeaveStatus::Approved->value)
            ->whereHas('leaveType', fn ($q) => $q->where('is_paid', false))
            ->whereDate('start_date', '<=', $periodEnd->toDateString())
            ->whereDate('end_date', '>=', $periodStart->toDateString())
            ->get()
            ->all();

        foreach ($unpaidApps as $unpaidApp) {
            $overlapStart = $unpaidApp->start_date->gt($periodStart) ? $unpaidApp->start_date : $periodStart;
            $overlapEnd = $unpaidApp->end_date->lt($periodEnd) ? $unpaidApp->end_date : $periodEnd;

            $unpaidDays += $this->leaveDayCalculator->calculateDays(
                $employment->branch,
                $unpaidApp->leaveType,
                $overlapStart,
                $overlapEnd,
                $unpaidApp->is_half_day && $unpaidApp->start_date->isSameDay($unpaidApp->end_date),
            );
        }

        if ($unpaidDays <= 0 || $basicSen <= 0) {
            return ['days' => 0.0, 'amount_sen' => 0];
        }

        $workingDaysInMonth = max(1, $this->leaveDayCalculator->countWorkingDays($employment->branch, $periodStart, $periodEnd));
        $amountSen = (int) round(($basicSen * min($unpaidDays, (float) $workingDaysInMonth)) / $workingDaysInMonth);

        return ['days' => $unpaidDays, 'amount_sen' => max(0, $amountSen)];
    }

    /**
     * @param  list<array{type: PayrollLineType, code: string, label_ms: string, label_en: string, amount_sen: int}>  $deductionLines
     */
    protected function appendRecurringDeductions(
        Employment $employment,
        int $basicSen,
        CarbonImmutable $periodStart,
        CarbonImmutable $periodEnd,
        array &$deductionLines,
        int &$otherDeductionsSen,
        int &$pcbReducibleSen,
    ): void {
        /** @var EmployeeDeduction $deduction */
        foreach ($employment->deductions as $deduction) {
            if (! $deduction->is_active || $deduction->effective_from->gt($periodEnd)) {
                continue;
            }
            if ($deduction->effective_to !== null && $deduction->effective_to->lt($periodStart)) {
                continue;
            }

            /** @var DeductionType|null $type */
            $type = $deduction->deductionType;
            if ($type === null || ! $type->is_active) {
                continue;
            }

            $amountSen = $deduction->amount_sen > 0
                ? $deduction->amount_sen
                : ($type->calculation_type === CalculationType::PercentOfBasic
                    ? (int) round(($basicSen * $type->default_percent_bps) / 10000)
                    : $type->default_amount_sen);

            if ($deduction->is_loan) {
                if ($deduction->remaining_balance_sen <= 0) {
                    continue;
                }
                $amountSen = min($amountSen, $deduction->remaining_balance_sen);
            }

            if ($amountSen <= 0) {
                continue;
            }

            $otherDeductionsSen += $amountSen;
            if ($type->reduces_pcb_taxable) {
                $pcbReducibleSen += $amountSen;
            }

            $deductionLines[] = [
                'type' => PayrollLineType::Deduction,
                'code' => $type->code,
                'label_ms' => $type->name_ms,
                'label_en' => $type->name_en,
                'amount_sen' => $amountSen,
            ];
        }
    }

    /**
     * @param  list<array{type: PayrollLineType, code: string, label_ms: string, label_en: string, amount_sen: int}>  $lines
     * @param  array{employee_sen: int, employer_sen: int}  $epf
     * @param  array{employee_sen: int, employer_sen: int}  $socso
     * @param  array{employee_sen: int, employer_sen: int}  $eis
     * @param  list<array{type: PayrollLineType, code: string, label_ms: string, label_en: string, amount_sen: int}>  $deductionLines
     */
    protected function appendStatutoryLines(
        array &$lines,
        array $epf,
        array $socso,
        array $eis,
        int $pcbSen,
        int $zakatSen,
        array $deductionLines,
    ): void {
        if ($epf['employee_sen'] > 0) {
            $lines[] = ['type' => PayrollLineType::Deduction, 'code' => 'EPF_EE', 'label_ms' => 'KWSP (Pekerja)', 'label_en' => 'EPF (Employee)', 'amount_sen' => $epf['employee_sen']];
        }
        if ($socso['employee_sen'] > 0) {
            $lines[] = ['type' => PayrollLineType::Deduction, 'code' => 'SOCSO_EE', 'label_ms' => 'PERKESO (Pekerja)', 'label_en' => 'SOCSO (Employee)', 'amount_sen' => $socso['employee_sen']];
        }
        if ($eis['employee_sen'] > 0) {
            $lines[] = ['type' => PayrollLineType::Deduction, 'code' => 'EIS_EE', 'label_ms' => 'SIP / EIS (Pekerja)', 'label_en' => 'EIS (Employee)', 'amount_sen' => $eis['employee_sen']];
        }
        if ($pcbSen > 0) {
            $lines[] = ['type' => PayrollLineType::Deduction, 'code' => 'PCB', 'label_ms' => 'Potongan Cukai Berjadual (PCB)', 'label_en' => 'Monthly Tax Deduction (PCB)', 'amount_sen' => $pcbSen];
        }
        if ($zakatSen > 0) {
            $lines[] = ['type' => PayrollLineType::Deduction, 'code' => 'ZAKAT', 'label_ms' => 'Potongan Zakat', 'label_en' => 'Zakat Deduction', 'amount_sen' => $zakatSen];
        }

        $lines = array_merge($lines, $deductionLines);

        if ($epf['employer_sen'] > 0) {
            $lines[] = ['type' => PayrollLineType::Employer, 'code' => 'EPF_ER', 'label_ms' => 'KWSP (Majikan)', 'label_en' => 'EPF (Employer)', 'amount_sen' => $epf['employer_sen']];
        }
        if ($socso['employer_sen'] > 0) {
            $lines[] = ['type' => PayrollLineType::Employer, 'code' => 'SOCSO_ER', 'label_ms' => 'PERKESO (Majikan)', 'label_en' => 'SOCSO (Employer)', 'amount_sen' => $socso['employer_sen']];
        }
        if ($eis['employer_sen'] > 0) {
            $lines[] = ['type' => PayrollLineType::Employer, 'code' => 'EIS_ER', 'label_ms' => 'SIP / EIS (Majikan)', 'label_en' => 'EIS (Employer)', 'amount_sen' => $eis['employer_sen']];
        }
    }

    protected function settleLoanInstallments(PayrollRun $run): void
    {
        if (($run->run_type ?? PayrollRunType::Regular) !== PayrollRunType::Regular) {
            return;
        }

        $periodStart = CarbonImmutable::create($run->year, $run->month, 1)->startOfMonth();
        $periodEnd = $periodStart->endOfMonth();

        /** @var list<PayrollItem> $items */
        $items = $run->items()->with('lines')->get()->all();

        foreach ($items as $item) {
            /** @var list<EmployeeDeduction> $loans */
            $loans = EmployeeDeduction::query()
                ->withoutGlobalScope('branch')
                ->with('deductionType')
                ->where('employment_id', $item->employment_id)
                ->where('is_loan', true)
                ->where('is_active', true)
                ->where('remaining_balance_sen', '>', 0)
                ->whereDate('effective_from', '<=', $periodEnd->toDateString())
                ->where(function ($q) use ($periodStart): void {
                    $q->whereNull('effective_to')
                        ->orWhereDate('effective_to', '>=', $periodStart->toDateString());
                })
                ->get()
                ->all();

            foreach ($loans as $loan) {
                $code = $loan->deductionType?->code;
                if ($code === null) {
                    continue;
                }

                $deductedLine = $item->lines
                    ->where('type', PayrollLineType::Deduction)
                    ->where('code', $code)
                    ->first();

                if ($deductedLine === null || $deductedLine->amount_sen <= 0) {
                    continue;
                }

                $newBalance = max(0, $loan->remaining_balance_sen - $deductedLine->amount_sen);
                $updates = ['remaining_balance_sen' => $newBalance];

                if ($newBalance === 0) {
                    $updates['is_active'] = false;
                    $updates['loan_settled_at'] = now();
                    $updates['effective_to'] = $run->pay_date->toDateString();
                }

                $loan->update($updates);
            }
        }
    }

    protected function bindOvertimeRequests(PayrollRun $run): void
    {
        if (! in_array($run->run_type ?? PayrollRunType::Regular, [PayrollRunType::Regular, PayrollRunType::FinalPay], true)) {
            return;
        }

        $periodStart = CarbonImmutable::create($run->year, $run->month, 1)->startOfMonth();
        $periodEnd = $periodStart->endOfMonth();
        $employmentIds = $run->items()->pluck('employment_id')->all();

        if ($employmentIds === []) {
            return;
        }

        OvertimeRequest::query()
            ->withoutGlobalScope('branch')
            ->where('branch_id', $run->branch_id)
            ->whereIn('employment_id', $employmentIds)
            ->where('status', OvertimeStatus::Approved->value)
            ->whereNull('payroll_run_id')
            ->whereBetween('work_date', [$periodStart->toDateString(), $periodEnd->toDateString()])
            ->update(['payroll_run_id' => $run->getKey()]);
    }

    /**
     * @param  list<array{type: PayrollLineType, code: string, label_ms: string, label_en: string, amount_sen: int}>  $lines
     */
    protected function appendApprovedClaims(Employment $employment, PayrollRun $run, array &$lines): int
    {
        $claims = Claim::query()
            ->withoutGlobalScope('branch')
            ->where('employment_id', $employment->getKey())
            ->where('status', ClaimStatus::Approved->value)
            ->where('pay_with_payroll', true)
            ->whereNull('payroll_run_id')
            ->where(function ($q) use ($run): void {
                $q->where('claim_year', '<', $run->year)
                    ->orWhere(function ($sub) use ($run): void {
                        $sub->where('claim_year', $run->year)
                            ->where('claim_month', '<=', $run->month);
                    });
            })
            ->get();

        $totalClaimsSen = (int) $claims->sum('total_amount_sen');
        if ($totalClaimsSen <= 0) {
            return 0;
        }

        $lines[] = [
            'type' => PayrollLineType::Earning,
            'code' => 'CLAIM',
            'label_ms' => 'Bayaran Balik Tuntutan ('.$claims->count().')',
            'label_en' => 'Approved Claims Reimbursement ('.$claims->count().')',
            'amount_sen' => $totalClaimsSen,
        ];

        return $totalClaimsSen;
    }

    protected function bindApprovedClaims(PayrollRun $run): void
    {
        if (($run->run_type ?? PayrollRunType::Regular) !== PayrollRunType::Regular) {
            return;
        }

        $employmentIds = $run->items()->pluck('employment_id')->all();
        if ($employmentIds === []) {
            return;
        }

        Claim::query()
            ->withoutGlobalScope('branch')
            ->where('branch_id', $run->branch_id)
            ->whereIn('employment_id', $employmentIds)
            ->where('status', ClaimStatus::Approved->value)
            ->where('pay_with_payroll', true)
            ->whereNull('payroll_run_id')
            ->where(function ($q) use ($run): void {
                $q->where('claim_year', '<', $run->year)
                    ->orWhere(function ($sub) use ($run): void {
                        $sub->where('claim_year', $run->year)
                            ->where('claim_month', '<=', $run->month);
                    });
            })
            ->update([
                'payroll_run_id' => $run->getKey(),
                'status' => ClaimStatus::Paid->value,
            ]);
    }
}
