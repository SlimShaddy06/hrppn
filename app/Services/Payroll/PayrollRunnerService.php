<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Enums\CalculationType;
use App\Enums\ClaimStatus;
use App\Enums\EmploymentStatus;
use App\Enums\LeaveStatus;
use App\Enums\LoanOverrideAction;
use App\Enums\OvertimeStatus;
use App\Enums\PayrollLineType;
use App\Enums\PayrollRunType;
use App\Enums\PayrollStatus;
use App\Enums\ProrateMethod;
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
use App\Models\PayrollRunLoanOverride;
use App\Models\PayrollRunOverride;
use App\Models\SalaryHistory;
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
                $reviewSnapshots = $this->snapshotReviewsForRun($run);
                $run->items()->delete();

                $runType = $run->run_type ?? PayrollRunType::Regular;
                $employments = $this->resolveTargetEmployments($run, $runType, $periodStart, $periodEnd);

                /** @var \Illuminate\Support\Collection<int, PayrollRunOverride> $overrides */
                $overrides = PayrollRunOverride::query()
                    ->withoutGlobalScope('branch')
                    ->where('payroll_run_id', $run->getKey())
                    ->get()
                    ->keyBy('employment_id');

                /** @var \Illuminate\Support\Collection<int, PayrollRunLoanOverride> $loanOverrides */
                $loanOverrides = PayrollRunLoanOverride::query()
                    ->withoutGlobalScope('branch')
                    ->where('payroll_run_id', $run->getKey())
                    ->get()
                    ->keyBy('employee_deduction_id');

                foreach ($employments as $employment) {
                    $override = $overrides->get($employment->getKey());
                    if ($override !== null && $override->is_excluded) {
                        continue;
                    }

                    $this->computeEmployeeItem(
                        run: $run,
                        runType: $runType,
                        employment: $employment,
                        periodStart: $periodStart,
                        periodEnd: $periodEnd,
                        minimumWageSen: $minimumWageSen,
                        override: $override,
                        loanOverrides: $loanOverrides,
                        reviewSnapshot: $reviewSnapshots[$employment->getKey()] ?? null,
                    );
                }

                return $this->refreshRunTotals($run, $actorId);
            });
        });
    }

    /**
     * Recompute a single employee's payroll item inside an unlocked run and update run totals.
     */
    public function computeSingleEmployee(PayrollRun $run, int $employmentId, ?int $actorId = null): ?PayrollItem
    {
        if ($run->isLocked()) {
            throw new LogicException(__('hrppn.errors.payroll_locked'));
        }

        $periodStart = CarbonImmutable::create($run->year, $run->month, 1)->startOfMonth();
        $periodEnd = $periodStart->endOfMonth();
        $minimumWageSen = (int) $this->settings->get('payroll', 'minimum_wage_sen', 170000, $run->branch_id);

        return app(BranchContext::class)->withoutTenancy(function () use ($run, $employmentId, $periodStart, $periodEnd, $minimumWageSen, $actorId): ?PayrollItem {
            return DB::transaction(function () use ($run, $employmentId, $periodStart, $periodEnd, $minimumWageSen, $actorId): ?PayrollItem {
                $reviewSnapshot = $this->snapshotReviewsForRun($run, $employmentId)[$employmentId] ?? null;

                PayrollItem::query()
                    ->withoutGlobalScope('branch')
                    ->where('payroll_run_id', $run->getKey())
                    ->where('employment_id', $employmentId)
                    ->delete();

                $runType = $run->run_type ?? PayrollRunType::Regular;

                /** @var PayrollRunOverride|null $override */
                $override = PayrollRunOverride::query()
                    ->withoutGlobalScope('branch')
                    ->where('payroll_run_id', $run->getKey())
                    ->where('employment_id', $employmentId)
                    ->first();

                $excludedJson = array_map('intval', $run->excluded_employment_ids ?? []);
                if (in_array($employmentId, $excludedJson, true) || ($override !== null && $override->is_excluded)) {
                    $this->refreshRunTotals($run, $actorId);

                    return null;
                }

                /** @var Employment|null $employment */
                $employment = Employment::query()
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
                    ->whereKey($employmentId)
                    ->first();

                if ($employment === null) {
                    $this->refreshRunTotals($run, $actorId);

                    return null;
                }

                /** @var \Illuminate\Support\Collection<int, PayrollRunLoanOverride> $loanOverrides */
                $loanOverrides = PayrollRunLoanOverride::query()
                    ->withoutGlobalScope('branch')
                    ->where('payroll_run_id', $run->getKey())
                    ->get()
                    ->keyBy('employee_deduction_id');

                $item = $this->computeEmployeeItem(
                    run: $run,
                    runType: $runType,
                    employment: $employment,
                    periodStart: $periodStart,
                    periodEnd: $periodEnd,
                    minimumWageSen: $minimumWageSen,
                    override: $override,
                    loanOverrides: $loanOverrides,
                    reviewSnapshot: $reviewSnapshot,
                );

                $this->refreshRunTotals($run, $actorId);

                return $item;
            });
        });
    }

    protected function refreshRunTotals(PayrollRun $run, ?int $actorId = null): PayrollRun
    {
        $totals = PayrollItem::query()
            ->withoutGlobalScope('branch')
            ->where('payroll_run_id', $run->getKey())
            ->toBase()
            ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(gross_salary_sen), 0) as gross, COALESCE(SUM(total_deductions_sen), 0) as ded, COALESCE(SUM(net_salary_sen), 0) as net, COALESCE(SUM(total_employer_cost_sen), 0) as emp')
            ->first();

        $run->update([
            'status' => PayrollStatus::Computed,
            'total_employees' => (int) ($totals->cnt ?? 0),
            'total_gross_sen' => (int) ($totals->gross ?? 0),
            'total_deductions_sen' => (int) ($totals->ded ?? 0),
            'total_net_sen' => (int) ($totals->net ?? 0),
            'total_employer_contributions_sen' => (int) ($totals->emp ?? 0),
            'computed_at' => now(),
            'computed_by' => $actorId ?? $run->computed_by,
        ]);

        return $run->fresh() ?? $run;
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
     * Safely reopen an Approved or Locked run back to Computed status,
     * reversing loan settlements and unbinding OT/claims if it was Locked.
     */
    public function reopen(PayrollRun $run, User $actor, string $reason): PayrollRun
    {
        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            throw new LogicException('Sebab buka semula gaji wajib diisi.');
        }

        if (! in_array($run->status, [PayrollStatus::Approved, PayrollStatus::Locked], true)) {
            return $run;
        }

        return app(BranchContext::class)->withoutTenancy(function () use ($run, $actor, $trimmedReason): PayrollRun {
            return DB::transaction(function () use ($run, $actor, $trimmedReason): PayrollRun {
                if ($run->status === PayrollStatus::Locked) {
                    $this->reverseLoanInstallments($run);

                    OvertimeRequest::query()
                        ->withoutGlobalScope('branch')
                        ->where('payroll_run_id', $run->getKey())
                        ->update(['payroll_run_id' => null]);

                    Claim::query()
                        ->withoutGlobalScope('branch')
                        ->where('payroll_run_id', $run->getKey())
                        ->update([
                            'payroll_run_id' => null,
                            'status' => ClaimStatus::Approved->value,
                        ]);
                }

                $run->update([
                    'status' => PayrollStatus::Computed,
                    'approved_by' => null,
                    'approved_at' => null,
                    'locked_at' => null,
                    'unlock_reason' => $trimmedReason,
                    'unlocked_at' => now(),
                    'unlocked_by' => $actor->getKey(),
                ]);

                return $run->fresh() ?? $run;
            });
        });
    }

    /**
     * Clone one-off adjustments from the previous month's regular payroll run.
     */
    public function cloneAdjustmentsFromPrevious(PayrollRun $run): int
    {
        if ($run->isLocked()) {
            throw new LogicException(__('hrppn.errors.payroll_locked'));
        }

        $prevYear = $run->month === 1 ? $run->year - 1 : $run->year;
        $prevMonth = $run->month === 1 ? 12 : $run->month - 1;

        return app(BranchContext::class)->withoutTenancy(function () use ($run, $prevYear, $prevMonth): int {
            /** @var PayrollRun|null $prevRun */
            $prevRun = PayrollRun::query()
                ->withoutGlobalScope('branch')
                ->where('branch_id', $run->branch_id)
                ->where('run_type', PayrollRunType::Regular->value)
                ->where('year', $prevYear)
                ->where('month', $prevMonth)
                ->orderByDesc('id')
                ->first();

            if ($prevRun === null) {
                return 0;
            }

            /** @var Collection<int, PayrollAdjustment> $prevAdjustments */
            $prevAdjustments = PayrollAdjustment::query()
                ->withoutGlobalScope('branch')
                ->where('payroll_run_id', $prevRun->getKey())
                ->get();

            $copied = 0;

            foreach ($prevAdjustments as $adj) {
                // Skip backdated arrears automatically — those shouldn't repeat next month
                if (strtoupper($adj->code) === 'TUNGGAKAN') {
                    continue;
                }

                $exists = PayrollAdjustment::query()
                    ->withoutGlobalScope('branch')
                    ->where('payroll_run_id', $run->getKey())
                    ->where('employment_id', $adj->employment_id)
                    ->where('code', $adj->code)
                    ->where('label_ms', $adj->label_ms)
                    ->exists();

                if ($exists) {
                    continue;
                }

                PayrollAdjustment::query()
                    ->withoutGlobalScope('branch')
                    ->create([
                        'branch_id' => $run->branch_id,
                        'payroll_run_id' => $run->getKey(),
                        'employment_id' => $adj->employment_id,
                        'type' => $adj->type,
                        'code' => $adj->code,
                        'label_ms' => $adj->label_ms,
                        'label_en' => $adj->label_en,
                        'amount_sen' => $adj->amount_sen,
                        'is_epf_applicable' => $adj->is_epf_applicable,
                        'is_socso_applicable' => $adj->is_socso_applicable,
                        'is_eis_applicable' => $adj->is_eis_applicable,
                        'is_pcb_applicable' => $adj->is_pcb_applicable,
                        'notes' => $adj->notes,
                    ]);

                $copied++;
            }

            return $copied;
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

        $excludedIds = array_values(array_filter(array_map('intval', $run->excluded_employment_ids ?? [])));
        if ($excludedIds !== []) {
            $baseQuery->whereNotIn('id', $excludedIds);
        }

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

        $selectedDeptIds = array_values(array_filter(array_map('intval', $run->selected_department_ids ?? [])));
        if ($selectedDeptIds !== []) {
            $baseQuery->whereIn('department_id', $selectedDeptIds);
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

    /**
     * @param  \Illuminate\Support\Collection<int, PayrollRunLoanOverride>  $loanOverrides
     * @param  array{is_reviewed: bool, reviewed_by: int|null, reviewed_at: \Illuminate\Support\Carbon|null, review_note: string|null, review_hash: string|null}|null  $reviewSnapshot
     */
    protected function computeEmployeeItem(
        PayrollRun $run,
        PayrollRunType $runType,
        Employment $employment,
        CarbonImmutable $periodStart,
        CarbonImmutable $periodEnd,
        int $minimumWageSen,
        ?PayrollRunOverride $override,
        \Illuminate\Support\Collection $loanOverrides,
        ?array $reviewSnapshot = null,
    ): ?PayrollItem {
        $isRegularOrFinal = in_array($runType, [PayrollRunType::Regular, PayrollRunType::FinalPay], true);
        $prorateMethodOverride = $run->prorate_method_override !== null
            ? ProrateMethod::tryFrom($run->prorate_method_override)
            : null;

        $basicSen = 0;
        $prorateRatio = 1.0;
        $allowancesSen = 0;
        $overtimeSen = 0;
        $epfWageSen = 0;
        $socsoWageSen = 0;
        $eisWageSen = 0;
        $pcbWageSen = 0;

        /** @var list<array{type: PayrollLineType, code: string, label_ms: string, label_en: string, amount_sen: int, employee_deduction_id?: int|null}> $lines */
        $lines = [];
        /** @var list<array{type: PayrollLineType, code: string, label_ms: string, label_en: string, amount_sen: int, employee_deduction_id?: int|null}> $deductionLines */
        $deductionLines = [];

        if ($isRegularOrFinal) {
            $basicResult = $this->resolveBasicSalaryForPeriod(
                employment: $employment,
                periodStart: $periodStart,
                periodEnd: $periodEnd,
                methodOverride: $prorateMethodOverride,
                override: $override,
            );

            $basicSen = $basicResult['amount_sen'];
            $prorateRatio = $basicResult['ratio'];

            $epfWageSen = $basicSen;
            $socsoWageSen = $basicSen;
            $eisWageSen = $basicSen;
            $pcbWageSen = $basicSen;

            $lines[] = [
                'type' => PayrollLineType::Earning,
                'code' => 'BASIC',
                'label_ms' => $basicResult['label_ms'],
                'label_en' => $basicResult['label_en'],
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

                if ($run->include_claims ?? true) {
                    $allowancesSen += $this->appendApprovedClaims($employment, $run, $lines);
                }
            }

            if ($run->include_overtime ?? true) {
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

        if ($isRegularOrFinal && ($run->include_unpaid_leave ?? true)) {
            $unpaidLeaveSen = $this->calculateUnpaidLeaveDeduction($employment, $basicSen, $periodStart, $periodEnd, $override);
            if ($unpaidLeaveSen['amount_sen'] > 0) {
                $deduct = $unpaidLeaveSen['amount_sen'];
                $epfWageSen = max(0, $epfWageSen - $deduct);
                $socsoWageSen = max(0, $socsoWageSen - $deduct);
                $eisWageSen = max(0, $eisWageSen - $deduct);
                $pcbWageSen = max(0, $pcbWageSen - $deduct);
                $otherDeductionsSen += $deduct;
                $labelSuffix = $unpaidLeaveSen['is_override'] ? ' [Ubah]' : '';
                $labelSuffixEn = $unpaidLeaveSen['is_override'] ? ' [Override]' : '';
                $deductionLines[] = [
                    'type' => PayrollLineType::Deduction,
                    'code' => 'UNPAID_LEAVE',
                    'label_ms' => "Potongan Cuti Tanpa Gaji ({$unpaidLeaveSen['days']} hari){$labelSuffix}",
                    'label_en' => "Unpaid Leave Deduction ({$unpaidLeaveSen['days']} days){$labelSuffixEn}",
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

        if ($runType === PayrollRunType::Regular && ($run->include_recurring_deductions ?? true)) {
            $this->appendRecurringDeductions(
                $employment,
                $basicSen,
                $periodStart,
                $periodEnd,
                $deductionLines,
                $otherDeductionsSen,
                $pcbReducibleSen,
                $loanOverrides,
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

        $effectiveBasicForMinWage = $override !== null && $override->override_basic_salary_sen !== null
            ? $override->override_basic_salary_sen
            : $employment->current_basic_salary_sen;
        $hasMinWageWarning = $runType === PayrollRunType::Regular
            && $minimumWageSen > 0
            && $effectiveBasicForMinWage < $minimumWageSen;

        $reviewHash = PayrollItem::makeReviewHash(
            basicSalarySen: $basicSen,
            prorateRatio: $prorateRatio,
            totalAllowancesSen: $allowancesSen,
            overtimeSen: $overtimeSen,
            grossSalarySen: $grossSen,
            totalDeductionsSen: $empTotalDeductions,
            netSalarySen: $empNetSen,
            totalEmployerCostSen: $empEmployerCost,
        );
        $preserveReview = $reviewSnapshot !== null
            && $reviewSnapshot['is_reviewed']
            && $reviewSnapshot['review_hash'] !== null
            && hash_equals($reviewSnapshot['review_hash'], $reviewHash);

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
            'is_reviewed' => $preserveReview,
            'reviewed_by' => $preserveReview ? $reviewSnapshot['reviewed_by'] : null,
            'reviewed_at' => $preserveReview ? $reviewSnapshot['reviewed_at'] : null,
            'review_note' => $preserveReview ? $reviewSnapshot['review_note'] : null,
            'review_hash' => $reviewHash,
            'notes' => $override?->notes,
        ]);

        foreach ($lines as $idx => $line) {
            PayrollItemLine::query()->create([
                'payroll_item_id' => $item->getKey(),
                'employee_deduction_id' => $line['employee_deduction_id'] ?? null,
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
     * @return array<int, array{is_reviewed: bool, reviewed_by: int|null, reviewed_at: \Illuminate\Support\Carbon|null, review_note: string|null, review_hash: string|null}>
     */
    protected function snapshotReviewsForRun(PayrollRun $run, ?int $employmentId = null): array
    {
        $query = PayrollItem::query()
            ->withoutGlobalScope('branch')
            ->where('payroll_run_id', $run->getKey())
            ->where('is_reviewed', true);

        if ($employmentId !== null) {
            $query->where('employment_id', $employmentId);
        }

        $snapshots = [];

        /** @var PayrollItem $existing */
        foreach ($query->get(['employment_id', 'is_reviewed', 'reviewed_by', 'reviewed_at', 'review_note', 'review_hash']) as $existing) {
            $snapshots[$existing->employment_id] = [
                'is_reviewed' => (bool) $existing->is_reviewed,
                'reviewed_by' => $existing->reviewed_by,
                'reviewed_at' => $existing->reviewed_at,
                'review_note' => $existing->review_note,
                'review_hash' => $existing->review_hash,
            ];
        }

        return $snapshots;
    }

    /**
     * Resolve basic salary considering:
     * 1) Explicit per-run PayrollRunOverride
     * 2) Mid-month SalaryHistory split (e.g. increment effective on the 16th)
     * 3) Future-dated SalaryHistory (so future increments don't leak into an earlier month)
     * 4) Standard prorated current_basic_salary_sen
     *
     * @return array{amount_sen: int, ratio: float, label_ms: string, label_en: string}
     */
    protected function resolveBasicSalaryForPeriod(
        Employment $employment,
        CarbonImmutable $periodStart,
        CarbonImmutable $periodEnd,
        ?ProrateMethod $methodOverride,
        ?PayrollRunOverride $override,
    ): array {
        // 1. Explicit per-run override always wins
        if ($override !== null && $override->override_basic_salary_sen !== null) {
            $prorate = $this->prorateCalculator->calculate(
                $employment,
                $periodStart,
                $periodEnd,
                $methodOverride,
                $override->override_basic_salary_sen,
            );

            return [
                'amount_sen' => $prorate['amount_sen'],
                'ratio' => $prorate['ratio'],
                'label_ms' => $prorate['is_prorated']
                    ? "Gaji Pokok Khas (Pro-rata {$prorate['active_units']}/{$prorate['total_units']})"
                    : 'Gaji Pokok Khas (Ubah Bulan Ini)',
                'label_en' => $prorate['is_prorated']
                    ? "Basic Salary Override (Pro-rated {$prorate['active_units']}/{$prorate['total_units']})"
                    : 'Basic Salary Override (This Run)',
            ];
        }

        // 2. Check for future-dated salary history after periodEnd
        /** @var SalaryHistory|null $futureChange */
        $futureChange = SalaryHistory::query()
            ->withoutGlobalScope('branch')
            ->where('employment_id', $employment->getKey())
            ->whereDate('effective_date', '>', $periodEnd->toDateString())
            ->orderBy('effective_date')
            ->orderBy('id')
            ->first();

        $effectiveBasicAsOfEnd = $futureChange !== null
            ? (int) $futureChange->old_amount_sen
            : (int) $employment->current_basic_salary_sen;

        // 3. Check for mid-month salary change inside (periodStart < effective_date <= periodEnd)
        /** @var SalaryHistory|null $midMonthChange */
        $midMonthChange = SalaryHistory::query()
            ->withoutGlobalScope('branch')
            ->where('employment_id', $employment->getKey())
            ->whereDate('effective_date', '>', $periodStart->toDateString())
            ->whereDate('effective_date', '<=', $periodEnd->toDateString())
            ->orderByDesc('effective_date')
            ->orderByDesc('id')
            ->first();

        if ($midMonthChange !== null && $midMonthChange->old_amount_sen > 0 && $midMonthChange->old_amount_sen !== $midMonthChange->new_amount_sen) {
            $effStart = $employment->joined_at->gt($periodStart)
                ? CarbonImmutable::instance($employment->joined_at)->startOfDay()
                : $periodStart;
            $effEnd = $employment->terminated_at !== null && $employment->terminated_at->lt($periodEnd)
                ? CarbonImmutable::instance($employment->terminated_at)->startOfDay()
                : $periodEnd;

            $changeDate = CarbonImmutable::instance($midMonthChange->effective_date)->startOfDay();

            if ($effStart->lt($changeDate) && $effEnd->gte($changeDate)) {
                $totalDays = $periodStart->daysInMonth;
                $oldDays = (int) $effStart->diffInDays($changeDate);
                $newDays = (int) $changeDate->diffInDays($effEnd) + 1;

                $oldPart = (int) round(($midMonthChange->old_amount_sen * $oldDays) / $totalDays);
                $newPart = (int) round(($effectiveBasicAsOfEnd * $newDays) / $totalDays);

                return [
                    'amount_sen' => max(0, $oldPart + $newPart),
                    'ratio' => round(min(1.0, ($oldDays + $newDays) / max(1, $totalDays)), 4),
                    'label_ms' => "Gaji Pokok (Split {$oldDays}h lama / {$newDays}h baharu)",
                    'label_en' => "Basic Salary (Split {$oldDays}d old / {$newDays}d new)",
                ];
            }
        }

        // 4. Standard prorated calculation using effective salary as of periodEnd
        $prorate = $this->prorateCalculator->calculate(
            $employment,
            $periodStart,
            $periodEnd,
            $methodOverride,
            $effectiveBasicAsOfEnd,
        );

        return [
            'amount_sen' => $prorate['amount_sen'],
            'ratio' => $prorate['ratio'],
            'label_ms' => $prorate['is_prorated']
                ? "Gaji Pokok (Pro-rata {$prorate['active_units']}/{$prorate['total_units']})"
                : 'Gaji Pokok',
            'label_en' => $prorate['is_prorated']
                ? "Basic Salary (Pro-rated {$prorate['active_units']}/{$prorate['total_units']})"
                : 'Basic Salary',
        ];
    }

    /**
     * @param  list<array{type: PayrollLineType, code: string, label_ms: string, label_en: string, amount_sen: int, employee_deduction_id?: int|null}>  $lines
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
     * @param  list<array{type: PayrollLineType, code: string, label_ms: string, label_en: string, amount_sen: int, employee_deduction_id?: int|null}>  $lines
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
     * @param  list<array{type: PayrollLineType, code: string, label_ms: string, label_en: string, amount_sen: int, employee_deduction_id?: int|null}>  $lines
     * @param  list<array{type: PayrollLineType, code: string, label_ms: string, label_en: string, amount_sen: int, employee_deduction_id?: int|null}>  $deductionLines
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
     * @return array{days: float, amount_sen: int, is_override: bool}
     */
    protected function calculateUnpaidLeaveDeduction(
        Employment $employment,
        int $basicSen,
        CarbonImmutable $periodStart,
        CarbonImmutable $periodEnd,
        ?PayrollRunOverride $override,
    ): array {
        $isOverride = false;

        if ($override !== null && $override->override_unpaid_leave_days !== null) {
            $unpaidDays = max(0.0, (float) $override->override_unpaid_leave_days);
            $isOverride = true;
        } else {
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
        }

        if ($unpaidDays <= 0 || $basicSen <= 0) {
            return ['days' => 0.0, 'amount_sen' => 0, 'is_override' => $isOverride];
        }

        $workingDaysInMonth = max(1, $this->leaveDayCalculator->countWorkingDays($employment->branch, $periodStart, $periodEnd));
        $amountSen = (int) round(($basicSen * min($unpaidDays, (float) $workingDaysInMonth)) / $workingDaysInMonth);

        return ['days' => $unpaidDays, 'amount_sen' => max(0, $amountSen), 'is_override' => $isOverride];
    }

    /**
     * @param  list<array{type: PayrollLineType, code: string, label_ms: string, label_en: string, amount_sen: int, employee_deduction_id?: int|null}>  $deductionLines
     * @param  \Illuminate\Support\Collection<int, PayrollRunLoanOverride>  $loanOverrides
     */
    protected function appendRecurringDeductions(
        Employment $employment,
        int $basicSen,
        CarbonImmutable $periodStart,
        CarbonImmutable $periodEnd,
        array &$deductionLines,
        int &$otherDeductionsSen,
        int &$pcbReducibleSen,
        \Illuminate\Support\Collection $loanOverrides,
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

            if ($deduction->is_loan && $deduction->remaining_balance_sen <= 0) {
                continue;
            }

            $labelMs = $type->name_ms;
            $labelEn = $type->name_en;

            /** @var PayrollRunLoanOverride|null $loanOverride */
            $loanOverride = $loanOverrides->get($deduction->getKey());

            if ($loanOverride !== null) {
                if ($loanOverride->action === LoanOverrideAction::Skip) {
                    continue;
                }

                if ($loanOverride->action === LoanOverrideAction::Settle && $deduction->is_loan) {
                    $amountSen = $deduction->remaining_balance_sen;
                    $labelMs .= ' (Selesai Penuh)';
                    $labelEn .= ' (Full Settlement)';
                } elseif ($loanOverride->action === LoanOverrideAction::Override && $loanOverride->override_amount_sen !== null) {
                    $amountSen = $loanOverride->override_amount_sen;
                    $labelMs .= ' (Ubah Bulan Ini)';
                    $labelEn .= ' (Adjusted This Run)';
                }
            }

            if ($deduction->is_loan) {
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
                'label_ms' => $labelMs,
                'label_en' => $labelEn,
                'amount_sen' => $amountSen,
                'employee_deduction_id' => (int) $deduction->getKey(),
            ];
        }
    }

    /**
     * @param  list<array{type: PayrollLineType, code: string, label_ms: string, label_en: string, amount_sen: int, employee_deduction_id?: int|null}>  $lines
     * @param  array{employee_sen: int, employer_sen: int}  $epf
     * @param  array{employee_sen: int, employer_sen: int}  $socso
     * @param  array{employee_sen: int, employer_sen: int}  $eis
     * @param  list<array{type: PayrollLineType, code: string, label_ms: string, label_en: string, amount_sen: int, employee_deduction_id?: int|null}>  $deductionLines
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

        /** @var list<PayrollItem> $items */
        $items = $run->items()->with('lines')->get()->all();

        foreach ($items as $item) {
            $deductionLines = $item->lines->where('type', PayrollLineType::Deduction);

            foreach ($deductionLines as $line) {
                if ($line->amount_sen <= 0) {
                    continue;
                }

                /** @var EmployeeDeduction|null $loan */
                $loan = null;

                if ($line->employee_deduction_id !== null) {
                    $loan = EmployeeDeduction::query()
                        ->withoutGlobalScope('branch')
                        ->whereKey($line->employee_deduction_id)
                        ->where('is_loan', true)
                        ->where('is_active', true)
                        ->where('remaining_balance_sen', '>', 0)
                        ->first();
                }

                if ($loan === null) {
                    continue;
                }

                $newBalance = max(0, $loan->remaining_balance_sen - $line->amount_sen);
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

    protected function reverseLoanInstallments(PayrollRun $run): void
    {
        if (($run->run_type ?? PayrollRunType::Regular) !== PayrollRunType::Regular) {
            return;
        }

        /** @var list<PayrollItem> $items */
        $items = $run->items()->with('lines')->get()->all();

        foreach ($items as $item) {
            $deductionLines = $item->lines
                ->where('type', PayrollLineType::Deduction)
                ->whereNotNull('employee_deduction_id');

            foreach ($deductionLines as $line) {
                if ($line->amount_sen <= 0) {
                    continue;
                }

                /** @var EmployeeDeduction|null $loan */
                $loan = EmployeeDeduction::query()
                    ->withoutGlobalScope('branch')
                    ->whereKey($line->employee_deduction_id)
                    ->where('is_loan', true)
                    ->first();

                if ($loan === null) {
                    continue;
                }

                $restoredBalance = $loan->total_loan_sen > 0
                    ? min($loan->total_loan_sen, $loan->remaining_balance_sen + $line->amount_sen)
                    : $loan->remaining_balance_sen + $line->amount_sen;

                $updates = ['remaining_balance_sen' => $restoredBalance];
                if (! $loan->is_active && $restoredBalance > 0 && $loan->loan_settled_at !== null) {
                    $updates['is_active'] = true;
                    $updates['loan_settled_at'] = null;
                    $updates['effective_to'] = null;
                }

                $loan->update($updates);
            }
        }
    }

    protected function bindOvertimeRequests(PayrollRun $run): void
    {
        if (! ($run->include_overtime ?? true)) {
            return;
        }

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
     * @param  list<array{type: PayrollLineType, code: string, label_ms: string, label_en: string, amount_sen: int, employee_deduction_id?: int|null}>  $lines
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
        if (! ($run->include_claims ?? true)) {
            return;
        }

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
