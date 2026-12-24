<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Actions\Employee\UpdateBasicSalaryAction;
use App\Enums\PayrollLineType;
use App\Enums\SalaryChangeReason;
use App\Models\Employment;
use App\Models\PayrollAdjustment;
use App\Models\PayrollRun;
use App\Support\BranchContext;
use App\Support\MoneyHelper;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class PayrollBulkIncrementService
{
    public function __construct(
        protected UpdateBasicSalaryAction $updateBasicSalary,
    ) {}

    /**
     * Apply individual (different) salary increments across multiple staff,
     * optionally generating backdated arrears adjustments inside the payroll run.
     *
     * Each entry supports:
     * - employment_id (int)
     * - mode ('fixed_rm' | 'percent' | 'new_salary')
     * - value (float|int|string — RM for fixed_rm/new_salary, % for percent)
     * - reason (SalaryChangeReason value)
     * - effective_date (Y-m-d)
     * - generate_arrears (bool)
     * - notes (string|null)
     *
     * @param  list<array<string, mixed>>  $entries
     * @return array{updated: int, arrears_created: int, arrears_total_sen: int}
     */
    public function apply(array $entries, ?PayrollRun $run = null): array
    {
        return app(BranchContext::class)->withoutTenancy(function () use ($entries, $run): array {
            return DB::transaction(function () use ($entries, $run): array {
                $updated = 0;
                $arrearsCreated = 0;
                $arrearsTotalSen = 0;

                foreach ($entries as $entry) {
                    $employmentId = (int) ($entry['employment_id'] ?? 0);
                    if ($employmentId <= 0) {
                        continue;
                    }

                    /** @var Employment|null $employment */
                    $employment = Employment::query()
                        ->withoutGlobalScope('branch')
                        ->find($employmentId);

                    if ($employment === null || $employment->is_archived) {
                        continue;
                    }

                    if ($run !== null && $employment->branch_id !== $run->branch_id) {
                        continue;
                    }

                    $oldSalarySen = (int) $employment->current_basic_salary_sen;
                    $mode = (string) ($entry['mode'] ?? 'fixed_rm');
                    $rawVal = $entry['value'] ?? 0;
                    $floatVal = is_numeric($rawVal) ? (float) $rawVal : 0.0;

                    if ($floatVal <= 0) {
                        continue;
                    }

                    $newSalarySen = match ($mode) {
                        'percent' => $oldSalarySen + (int) round(($oldSalarySen * ($floatVal * 100)) / 10000),
                        'new_salary' => MoneyHelper::toCents($floatVal),
                        default => $oldSalarySen + MoneyHelper::toCents($floatVal),
                    };

                    if ($newSalarySen === $oldSalarySen) {
                        continue;
                    }

                    $effectiveDate = CarbonImmutable::parse((string) ($entry['effective_date'] ?? now()->startOfMonth()->toDateString()))->startOfDay();
                    $reason = SalaryChangeReason::tryFrom((string) ($entry['reason'] ?? '')) ?? SalaryChangeReason::AnnualIncrement;
                    $notes = isset($entry['notes']) && trim((string) $entry['notes']) !== ''
                        ? trim((string) $entry['notes'])
                        : null;

                    $this->updateBasicSalary->execute(
                        employment: $employment,
                        newAmountSen: $newSalarySen,
                        effectiveDate: $effectiveDate,
                        reason: $reason,
                        notes: $notes,
                    );
                    $updated++;

                    // Optionally generate arrears if effective date is before the current run month and salary increased
                    $generateArrears = (bool) ($entry['generate_arrears'] ?? false);
                    $diffPerMonthSen = $newSalarySen - $oldSalarySen;

                    if ($run !== null && ! $run->isLocked() && $generateArrears && $diffPerMonthSen > 0) {
                        $runStart = CarbonImmutable::create($run->year, $run->month, 1)->startOfMonth();
                        $effMonthStart = $effectiveDate->startOfMonth();

                        if ($effMonthStart->lt($runStart)) {
                            $monthsElapsed = $this->countElapsedMonths($effMonthStart, $runStart);
                            if ($monthsElapsed > 0) {
                                $arrearsSen = $diffPerMonthSen * $monthsElapsed;
                                $periodRange = $effMonthStart->locale('ms')->translatedFormat('M Y')
                                    .($monthsElapsed > 1
                                        ? '–'.$runStart->subMonth()->locale('ms')->translatedFormat('M Y')
                                        : '');

                                PayrollAdjustment::query()
                                    ->withoutGlobalScope('branch')
                                    ->create([
                                        'branch_id' => $run->branch_id,
                                        'payroll_run_id' => $run->getKey(),
                                        'employment_id' => $employment->getKey(),
                                        'type' => PayrollLineType::Earning,
                                        'code' => 'TUNGGAKAN',
                                        'label_ms' => "Tunggakan Kenaikan Gaji ({$monthsElapsed} bln: {$periodRange})",
                                        'label_en' => "Salary Increment Arrears ({$monthsElapsed} mo: {$periodRange})",
                                        'amount_sen' => $arrearsSen,
                                        'is_epf_applicable' => true,
                                        'is_socso_applicable' => true,
                                        'is_eis_applicable' => true,
                                        'is_pcb_applicable' => true,
                                        'notes' => $notes ?? $reason->getLabel(),
                                    ]);

                                $arrearsCreated++;
                                $arrearsTotalSen += $arrearsSen;
                            }
                        }
                    }
                }

                return [
                    'updated' => $updated,
                    'arrears_created' => $arrearsCreated,
                    'arrears_total_sen' => $arrearsTotalSen,
                ];
            });
        });
    }

    protected function countElapsedMonths(CarbonImmutable $fromStart, CarbonImmutable $runStart): int
    {
        return max(0, (($runStart->year - $fromStart->year) * 12) + ($runStart->month - $fromStart->month));
    }
}
