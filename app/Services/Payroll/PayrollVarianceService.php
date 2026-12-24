<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Enums\PayrollRunType;
use App\Enums\PayrollStatus;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Support\MoneyHelper;

class PayrollVarianceService
{
    /**
     * Compare a payroll run against the previous month's regular payroll run for the same branch.
     *
     * @return array{
     *     previous_run: PayrollRun|null,
     *     summary: array{
     *         headcount_diff: int,
     *         gross_diff_sen: int,
     *         deductions_diff_sen: int,
     *         net_diff_sen: int,
     *         employer_diff_sen: int
     *     },
     *     new_joiners: list<array{staff_no: string, employee_name: string, net_sen: int}>,
     *     leavers: list<array{staff_no: string, employee_name: string, previous_net_sen: int}>,
     *     changed_items: list<array{
     *         staff_no: string,
     *         employee_name: string,
     *         previous_net_sen: int,
     *         current_net_sen: int,
     *         diff_sen: int,
     *         reasons: list<string>
     *     }>
     * }
     */
    public function compareWithPrevious(PayrollRun $currentRun): array
    {
        $prevYear = $currentRun->month === 1 ? $currentRun->year - 1 : $currentRun->year;
        $prevMonth = $currentRun->month === 1 ? 12 : $currentRun->month - 1;

        /** @var PayrollRun|null $previousRun */
        $previousRun = PayrollRun::query()
            ->withoutGlobalScope('branch')
            ->where('branch_id', $currentRun->branch_id)
            ->where('run_type', PayrollRunType::Regular->value)
            ->where('year', $prevYear)
            ->where('month', $prevMonth)
            ->whereIn('status', [PayrollStatus::Computed->value, PayrollStatus::Approved->value, PayrollStatus::Locked->value])
            ->orderByDesc('id')
            ->first();

        if ($previousRun === null) {
            return [
                'previous_run' => null,
                'summary' => [
                    'headcount_diff' => $currentRun->total_employees,
                    'gross_diff_sen' => $currentRun->total_gross_sen,
                    'deductions_diff_sen' => $currentRun->total_deductions_sen,
                    'net_diff_sen' => $currentRun->total_net_sen,
                    'employer_diff_sen' => $currentRun->total_employer_contributions_sen,
                ],
                'new_joiners' => [],
                'leavers' => [],
                'changed_items' => [],
            ];
        }

        $currentItems = $currentRun->items()->withoutGlobalScope('branch')->get()->keyBy('employment_id');
        $previousItems = $previousRun->items()->withoutGlobalScope('branch')->get()->keyBy('employment_id');

        $newJoiners = [];
        $leavers = [];
        $changedItems = [];

        /** @var PayrollItem $item */
        foreach ($currentItems as $empId => $item) {
            /** @var PayrollItem|null $prevItem */
            $prevItem = $previousItems->get($empId);
            if ($prevItem === null) {
                $newJoiners[] = [
                    'staff_no' => $item->staff_no,
                    'employee_name' => $item->employee_name,
                    'net_sen' => $item->net_salary_sen,
                ];

                continue;
            }

            $diffSen = $item->net_salary_sen - $prevItem->net_salary_sen;
            if ($diffSen !== 0) {
                $changedItems[] = [
                    'staff_no' => $item->staff_no,
                    'employee_name' => $item->employee_name,
                    'previous_net_sen' => $prevItem->net_salary_sen,
                    'current_net_sen' => $item->net_salary_sen,
                    'diff_sen' => $diffSen,
                    'reasons' => $this->buildChangeReasons($prevItem, $item),
                ];
            }
        }

        /** @var PayrollItem $prevItem */
        foreach ($previousItems as $empId => $prevItem) {
            if (! $currentItems->has($empId)) {
                $leavers[] = [
                    'staff_no' => $prevItem->staff_no,
                    'employee_name' => $prevItem->employee_name,
                    'previous_net_sen' => $prevItem->net_salary_sen,
                ];
            }
        }

        return [
            'previous_run' => $previousRun,
            'summary' => [
                'headcount_diff' => $currentRun->total_employees - $previousRun->total_employees,
                'gross_diff_sen' => $currentRun->total_gross_sen - $previousRun->total_gross_sen,
                'deductions_diff_sen' => $currentRun->total_deductions_sen - $previousRun->total_deductions_sen,
                'net_diff_sen' => $currentRun->total_net_sen - $previousRun->total_net_sen,
                'employer_diff_sen' => $currentRun->total_employer_contributions_sen - $previousRun->total_employer_contributions_sen,
            ],
            'new_joiners' => $newJoiners,
            'leavers' => $leavers,
            'changed_items' => $changedItems,
        ];
    }

    /**
     * @return list<string>
     */
    protected function buildChangeReasons(PayrollItem $prev, PayrollItem $curr): array
    {
        $isEn = app()->getLocale() === 'en';
        $reasons = [];

        $components = [
            [$isEn ? 'Basic' : 'Gaji Pokok', $curr->basic_salary_sen - $prev->basic_salary_sen],
            [$isEn ? 'Allowances/Adj' : 'Elaun/Pelarasan', $curr->total_allowances_sen - $prev->total_allowances_sen],
            ['OT', $curr->overtime_sen - $prev->overtime_sen],
            [$isEn ? 'Loans/Other Ded' : 'Hutang/Pot. Lain', -($curr->other_deductions_sen - $prev->other_deductions_sen)],
            [
                $isEn ? 'Statutory/PCB' : 'Berkanun/PCB',
                -(($curr->epf_employee_sen + $curr->socso_employee_sen + $curr->eis_employee_sen + $curr->pcb_sen + $curr->zakat_sen)
                - ($prev->epf_employee_sen + $prev->socso_employee_sen + $prev->eis_employee_sen + $prev->pcb_sen + $prev->zakat_sen)),
            ],
        ];

        foreach ($components as [$label, $delta]) {
            if ($delta === 0) {
                continue;
            }
            $sign = $delta > 0 ? '+' : '-';
            $reasons[] = "{$label} {$sign}".MoneyHelper::formatCents(abs($delta));
        }

        return $reasons;
    }
}
