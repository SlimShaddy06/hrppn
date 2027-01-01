<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Enums\ClaimStatus;
use App\Enums\LeaveStatus;
use App\Enums\LoanOverrideAction;
use App\Enums\OvertimeStatus;
use App\Models\Claim;
use App\Models\EmployeeDeduction;
use App\Models\LeaveApplication;
use App\Models\OvertimeRequest;
use App\Models\PayrollAdjustment;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\PayrollRunLoanOverride;
use App\Models\PayrollRunOverride;
use App\Models\SalaryHistory;
use App\Support\BranchContext;
use Carbon\CarbonImmutable;

class PayrollPreflightService
{
    /**
     * Gather actionable pre-flight checks & operational summaries for a payroll run.
     *
     * @return array{
     *     pending_ot_count: int,
     *     pending_claims_count: int,
     *     pending_unpaid_leave_count: int,
     *     min_wage_warning_count: int,
     *     low_net_warning_count: int,
     *     maturing_loans_count: int,
     *     salary_changes_count: int,
     *     adjustments_count: int,
     *     overrides_count: int,
     *     excluded_count: int,
     *     loan_overrides_count: int,
     * }
     */
    public function inspect(PayrollRun $run): array
    {
        $periodStart = CarbonImmutable::create($run->year, $run->month, 1)->startOfMonth();
        $periodEnd = $periodStart->endOfMonth();

        return app(BranchContext::class)->withoutTenancy(function () use ($run, $periodStart, $periodEnd): array {
            $pendingOtCount = OvertimeRequest::query()
                ->withoutGlobalScope('branch')
                ->where('branch_id', $run->branch_id)
                ->where('status', OvertimeStatus::Pending->value)
                ->whereNull('payroll_run_id')
                ->whereDate('work_date', '<=', $periodEnd->toDateString())
                ->count();

            $pendingClaimsCount = Claim::query()
                ->withoutGlobalScope('branch')
                ->where('branch_id', $run->branch_id)
                ->where('status', ClaimStatus::Pending->value)
                ->where('pay_with_payroll', true)
                ->where(function ($q) use ($run): void {
                    $q->where('claim_year', '<', $run->year)
                        ->orWhere(function ($sub) use ($run): void {
                            $sub->where('claim_year', $run->year)
                                ->where('claim_month', '<=', $run->month);
                        });
                })
                ->count();

            $pendingUnpaidLeaveCount = LeaveApplication::query()
                ->withoutGlobalScope('branch')
                ->where('branch_id', $run->branch_id)
                ->where('status', LeaveStatus::Pending->value)
                ->whereHas('leaveType', fn ($q) => $q->where('is_paid', false))
                ->whereDate('start_date', '<=', $periodEnd->toDateString())
                ->whereDate('end_date', '>=', $periodStart->toDateString())
                ->count();

            $minWageWarningCount = PayrollItem::query()
                ->withoutGlobalScope('branch')
                ->where('payroll_run_id', $run->getKey())
                ->where('has_minimum_wage_warning', true)
                ->count();

            $lowNetWarningCount = PayrollItem::query()
                ->withoutGlobalScope('branch')
                ->where('payroll_run_id', $run->getKey())
                ->where('gross_salary_sen', '>', 0)
                ->whereRaw('total_deductions_sen >= gross_salary_sen')
                ->count();

            $maturingLoansCount = EmployeeDeduction::query()
                ->withoutGlobalScope('branch')
                ->where('branch_id', $run->branch_id)
                ->where('is_loan', true)
                ->where('is_active', true)
                ->where('remaining_balance_sen', '>', 0)
                ->whereColumn('remaining_balance_sen', '<=', 'amount_sen')
                ->count();

            $salaryChangesCount = SalaryHistory::query()
                ->withoutGlobalScope('branch')
                ->where('branch_id', $run->branch_id)
                ->whereBetween('effective_date', [$periodStart->toDateString(), $periodEnd->toDateString()])
                ->count();

            $adjustmentsCount = PayrollAdjustment::query()
                ->withoutGlobalScope('branch')
                ->where('payroll_run_id', $run->getKey())
                ->count();

            $overridesCount = PayrollRunOverride::query()
                ->withoutGlobalScope('branch')
                ->where('payroll_run_id', $run->getKey())
                ->where(function ($q): void {
                    $q->where('is_excluded', true)
                        ->orWhereNotNull('override_basic_salary_sen')
                        ->orWhereNotNull('override_unpaid_leave_days');
                })
                ->count();

            $excludedFromTable = PayrollRunOverride::query()
                ->withoutGlobalScope('branch')
                ->where('payroll_run_id', $run->getKey())
                ->where('is_excluded', true)
                ->pluck('employment_id')
                ->all();

            $excludedFromJson = array_map('intval', $run->excluded_employment_ids ?? []);
            $excludedCount = count(array_unique(array_merge($excludedFromTable, $excludedFromJson)));

            $loanOverridesCount = PayrollRunLoanOverride::query()
                ->withoutGlobalScope('branch')
                ->where('payroll_run_id', $run->getKey())
                ->where('action', '!=', LoanOverrideAction::Normal->value)
                ->count();

            return [
                'pending_ot_count' => $pendingOtCount,
                'pending_claims_count' => $pendingClaimsCount,
                'pending_unpaid_leave_count' => $pendingUnpaidLeaveCount,
                'min_wage_warning_count' => $minWageWarningCount,
                'low_net_warning_count' => $lowNetWarningCount,
                'maturing_loans_count' => $maturingLoansCount,
                'salary_changes_count' => $salaryChangesCount,
                'adjustments_count' => $adjustmentsCount,
                'overrides_count' => $overridesCount,
                'excluded_count' => $excludedCount,
                'loan_overrides_count' => $loanOverridesCount,
            ];
        });
    }
}
