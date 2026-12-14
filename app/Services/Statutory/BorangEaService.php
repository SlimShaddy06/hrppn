<?php

declare(strict_types=1);

namespace App\Services\Statutory;

use App\Enums\PayrollLineType;
use App\Enums\PayrollStatus;
use App\Models\Branch;
use App\Models\Employment;
use App\Models\PayrollItem;
use App\Models\PayrollItemLine;
use Illuminate\Support\Collection;

class BorangEaService
{
    /**
     * Aggregate annual Borang EA remuneration data for a single employment in a tax year.
     *
     * @return array{
     *     year: int,
     *     branch: Branch,
     *     employment: Employment,
     *     months_paid: int,
     *     basic_sen: int,
     *     allowances_sen: int,
     *     overtime_sen: int,
     *     gross_sen: int,
     *     epf_employee_sen: int,
     *     socso_employee_sen: int,
     *     eis_employee_sen: int,
     *     pcb_sen: int,
     *     zakat_sen: int,
     *     net_sen: int,
     *     allowance_breakdown: array<string, array{label_ms: string, label_en: string, amount_sen: int}>
     * }
     */
    public function forEmployment(Employment $employment, int $year): array
    {
        $employment->loadMissing(['branch', 'employee', 'department', 'position']);

        /** @var Collection<int, PayrollItem> $items */
        $items = PayrollItem::query()
            ->withoutGlobalScope('branch')
            ->with(['lines', 'payrollRun'])
            ->where('branch_id', $employment->branch_id)
            ->where('employee_id', $employment->employee_id)
            ->whereHas('payrollRun', fn ($q) => $q->where('year', $year)->whereIn('status', [
                PayrollStatus::Approved->value,
                PayrollStatus::Locked->value,
            ]))
            ->get();

        $allowanceBreakdown = [];
        foreach ($items as $item) {
            /** @var PayrollItemLine $line */
            foreach ($item->lines as $line) {
                if ($line->type !== PayrollLineType::Earning || in_array($line->code, ['BASIC', 'OVERTIME'], true)) {
                    continue;
                }
                if (! isset($allowanceBreakdown[$line->code])) {
                    $allowanceBreakdown[$line->code] = [
                        'label_ms' => $line->label_ms,
                        'label_en' => $line->label_en,
                        'amount_sen' => 0,
                    ];
                }
                $allowanceBreakdown[$line->code]['amount_sen'] += $line->amount_sen;
            }
        }

        return [
            'year' => $year,
            'branch' => $employment->branch,
            'employment' => $employment,
            'months_paid' => $items->count(),
            'basic_sen' => (int) $items->sum('basic_salary_sen'),
            'allowances_sen' => (int) $items->sum('total_allowances_sen'),
            'overtime_sen' => (int) $items->sum('overtime_sen'),
            'gross_sen' => (int) $items->sum('gross_salary_sen'),
            'epf_employee_sen' => (int) $items->sum('epf_employee_sen'),
            'socso_employee_sen' => (int) $items->sum('socso_employee_sen'),
            'eis_employee_sen' => (int) $items->sum('eis_employee_sen'),
            'pcb_sen' => (int) $items->sum('pcb_sen'),
            'zakat_sen' => (int) $items->sum('zakat_sen'),
            'net_sen' => (int) $items->sum('net_salary_sen'),
            'allowance_breakdown' => $allowanceBreakdown,
        ];
    }

    /**
     * Aggregate annual Borang E (Employer Annual Return) summary for a branch.
     *
     * @return array{
     *     year: int,
     *     branch: Branch,
     *     employee_count: int,
     *     total_gross_sen: int,
     *     total_epf_employee_sen: int,
     *     total_epf_employer_sen: int,
     *     total_socso_sen: int,
     *     total_eis_sen: int,
     *     total_pcb_sen: int,
     *     total_zakat_sen: int,
     *     total_net_sen: int
     * }
     */
    public function borangESummary(Branch $branch, int $year): array
    {
        $items = PayrollItem::query()
            ->withoutGlobalScope('branch')
            ->where('branch_id', $branch->getKey())
            ->whereHas('payrollRun', fn ($q) => $q->where('year', $year)->whereIn('status', [
                PayrollStatus::Approved->value,
                PayrollStatus::Locked->value,
            ]))
            ->get();

        return [
            'year' => $year,
            'branch' => $branch,
            'employee_count' => $items->pluck('employee_id')->unique()->count(),
            'total_gross_sen' => (int) $items->sum('gross_salary_sen'),
            'total_epf_employee_sen' => (int) $items->sum('epf_employee_sen'),
            'total_epf_employer_sen' => (int) $items->sum('epf_employer_sen'),
            'total_socso_sen' => (int) $items->sum('socso_employee_sen') + (int) $items->sum('socso_employer_sen'),
            'total_eis_sen' => (int) $items->sum('eis_employee_sen') + (int) $items->sum('eis_employer_sen'),
            'total_pcb_sen' => (int) $items->sum('pcb_sen'),
            'total_zakat_sen' => (int) $items->sum('zakat_sen'),
            'total_net_sen' => (int) $items->sum('net_salary_sen'),
        ];
    }
}
