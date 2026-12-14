<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\CalculationType;
use App\Models\AllowanceType;
use App\Models\Branch;
use App\Models\DeductionType;
use App\Models\EmployeeAllowance;
use App\Models\Employment;
use App\Models\PayrollRun;
use App\Services\Payroll\PayrollRunnerService;
use App\Support\BranchContext;
use Illuminate\Database\Seeder;

class AllowanceAndDeductionSeeder extends Seeder
{
    public function run(): void
    {
        $runner = app(PayrollRunnerService::class);
        $branches = Branch::query()->where('is_active', true)->get();

        foreach ($branches as $branch) {
            app(BranchContext::class)->setBranch($branch);

            /** @var AllowanceType $cola */
            $cola = AllowanceType::query()->updateOrCreate(
                ['branch_id' => $branch->getKey(), 'code' => 'COLA'],
                [
                    'name_ms' => 'Elaun Sara Hidup (Contoh)',
                    'name_en' => 'Cost of Living Allowance (Sample)',
                    'calculation_type' => CalculationType::Fixed,
                    'default_amount_sen' => 25000,
                    'is_recurring' => true,
                    'is_epf_applicable' => true,
                    'is_socso_applicable' => true,
                    'is_eis_applicable' => true,
                    'is_pcb_applicable' => true,
                    'is_active' => true,
                ],
            );

            AllowanceType::query()->updateOrCreate(
                ['branch_id' => $branch->getKey(), 'code' => 'HOUSING'],
                [
                    'name_ms' => 'Elaun Perumahan (Contoh)',
                    'name_en' => 'Housing Allowance (Sample)',
                    'calculation_type' => CalculationType::Fixed,
                    'default_amount_sen' => 30000,
                    'is_recurring' => true,
                    'is_epf_applicable' => true,
                    'is_socso_applicable' => true,
                    'is_eis_applicable' => true,
                    'is_pcb_applicable' => true,
                    'is_active' => true,
                ],
            );

            DeductionType::query()->updateOrCreate(
                ['branch_id' => $branch->getKey(), 'code' => 'KOPERASI'],
                [
                    'name_ms' => 'Pinjaman Koperasi (Contoh)',
                    'name_en' => 'Cooperative Loan (Sample)',
                    'calculation_type' => CalculationType::Fixed,
                    'default_amount_sen' => 15000,
                    'is_recurring' => true,
                    'reduces_pcb_taxable' => false,
                    'is_active' => true,
                ],
            );

            DeductionType::query()->updateOrCreate(
                ['branch_id' => $branch->getKey(), 'code' => 'TABUNG_HAJI'],
                [
                    'name_ms' => 'Potongan Tabung Haji (Contoh)',
                    'name_en' => 'Tabung Haji Deduction (Sample)',
                    'calculation_type' => CalculationType::Fixed,
                    'default_amount_sen' => 10000,
                    'is_recurring' => true,
                    'reduces_pcb_taxable' => false,
                    'is_active' => true,
                ],
            );

            // Attach sample COLA to active employments in branch if none yet
            $employments = Employment::query()
                ->where('is_archived', false)
                ->get();

            foreach ($employments as $employment) {
                if (! $employment->allowances()->exists()) {
                    EmployeeAllowance::query()->create([
                        'employment_id' => $employment->getKey(),
                        'allowance_type_id' => $cola->getKey(),
                        'amount_sen' => 25000,
                        'effective_from' => now()->startOfMonth()->toDateString(),
                        'is_active' => true,
                    ]);
                }
            }

            // Seed & lock sample current month payroll run so demo staff & admins have payslips ready
            $year = (int) now()->year;
            $month = (int) now()->month;

            /** @var PayrollRun $run */
            $run = PayrollRun::query()->firstOrCreate(
                ['branch_id' => $branch->getKey(), 'year' => $year, 'month' => $month],
                [
                    'period_label' => now()->locale('ms')->translatedFormat('F Y'),
                    'pay_date' => now()->endOfMonth()->toDateString(),
                ],
            );

            if (! $run->isLocked()) {
                $run = $runner->compute($run);
                if ($branch->users()->exists()) {
                    $approver = $branch->users()->first();
                    if ($approver !== null) {
                        $run = $runner->approve($run, $approver);
                        $runner->lock($run);
                    }
                }
            }
        }

        app(BranchContext::class)->clear();
    }
}
