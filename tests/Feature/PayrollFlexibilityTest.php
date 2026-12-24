<?php

declare(strict_types=1);

use App\Actions\Employee\UpdateBasicSalaryAction;
use App\Enums\EmploymentStatus;
use App\Enums\LoanOverrideAction;
use App\Enums\OvertimeDayType;
use App\Enums\OvertimeStatus;
use App\Enums\PayrollLineType;
use App\Enums\PayrollRunType;
use App\Enums\PayrollStatus;
use App\Enums\SalaryChangeReason;
use App\Filament\Resources\PayrollRuns\Pages\ListPayrollRuns;
use App\Filament\Resources\PayrollRuns\Pages\ViewPayrollRun;
use App\Imports\PayrollAdjustmentsImport;
use App\Models\Branch;
use App\Models\DeductionType;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeDeduction;
use App\Models\Employment;
use App\Models\EmploymentType;
use App\Models\OvertimeRequest;
use App\Models\PayrollAdjustment;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\PayrollRunLoanOverride;
use App\Models\PayrollRunOverride;
use App\Models\User;
use App\Services\Payroll\PayrollBulkIncrementService;
use App\Services\Payroll\PayrollPreflightService;
use App\Services\Payroll\PayrollRunnerService;
use App\Services\Payroll\PayrollVarianceService;
use App\Support\BranchContext;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed();
});

it('handles per-run basic salary override, exclusion, and single-employee recompute', function (): void {
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    $admin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);

    $empA = Employee::query()->create(['full_name' => 'Aina Override', 'ic_no' => '940101-11-5001', 'date_of_birth' => '1994-01-01']);
    $jobA = Employment::query()->create([
        'employee_id' => $empA->getKey(),
        'staff_no' => 'PPKBESUT-OV-01',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2024-01-01',
        'current_basic_salary_sen' => 250000,
        'status' => EmploymentStatus::Active,
    ]);

    $empB = Employee::query()->create(['full_name' => 'Bakar Excluded', 'ic_no' => '940202-11-5002', 'date_of_birth' => '1994-02-02']);
    $jobB = Employment::query()->create([
        'employee_id' => $empB->getKey(),
        'staff_no' => 'PPKBESUT-OV-02',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2024-01-01',
        'current_basic_salary_sen' => 250000,
        'status' => EmploymentStatus::Active,
    ]);

    $run = PayrollRun::query()->create([
        'year' => 2027,
        'month' => 7,
        'run_type' => PayrollRunType::Regular,
        'status' => PayrollStatus::Draft,
    ]);

    PayrollRunOverride::query()->create([
        'payroll_run_id' => $run->getKey(),
        'employment_id' => $jobA->getKey(),
        'override_basic_salary_sen' => 310000,
        'notes' => 'Gaji khas pemangkuan',
    ]);

    PayrollRunOverride::query()->create([
        'payroll_run_id' => $run->getKey(),
        'employment_id' => $jobB->getKey(),
        'is_excluded' => true,
        'notes' => 'Tahan gaji bulan ini',
    ]);

    $runner = app(PayrollRunnerService::class);
    $computed = $runner->compute($run, $admin->getKey());

    /** @var PayrollItem|null $itemA */
    $itemA = $computed->items()->where('employment_id', $jobA->getKey())->first();
    /** @var PayrollItem|null $itemB */
    $itemB = $computed->items()->where('employment_id', $jobB->getKey())->first();

    expect($itemA)->not->toBeNull();
    expect($itemA->basic_salary_sen)->toBe(310000);
    expect($itemB)->toBeNull();

    // Update override and recompute just employee A
    PayrollRunOverride::query()
        ->where('payroll_run_id', $run->getKey())
        ->where('employment_id', $jobA->getKey())
        ->update(['override_basic_salary_sen' => 330000]);

    $recomputedA = $runner->computeSingleEmployee($computed, $jobA->getKey(), $admin->getKey());
    expect($recomputedA?->basic_salary_sen)->toBe(330000);
});

it('handles differential increments with automatic backdated arrears and future/mid-month salary protection', function (): void {
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    $admin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);

    $emp1 = Employee::query()->create(['full_name' => 'Staf Merit A', 'ic_no' => '930101-11-5101', 'date_of_birth' => '1993-01-01']);
    $job1 = Employment::query()->create([
        'employee_id' => $emp1->getKey(),
        'staff_no' => 'PPKBESUT-INC-01',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2024-01-01',
        'current_basic_salary_sen' => 200000, // RM 2,000
        'status' => EmploymentStatus::Active,
    ]);

    $emp2 = Employee::query()->create(['full_name' => 'Staf Merit B', 'ic_no' => '930202-11-5102', 'date_of_birth' => '1993-02-02']);
    $job2 = Employment::query()->create([
        'employee_id' => $emp2->getKey(),
        'staff_no' => 'PPKBESUT-INC-02',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2024-01-01',
        'current_basic_salary_sen' => 300000, // RM 3,000
        'status' => EmploymentStatus::Active,
    ]);

    $emp3 = Employee::query()->create(['full_name' => 'Staf MidMonth', 'ic_no' => '930303-11-5103', 'date_of_birth' => '1993-03-03']);
    $job3 = Employment::query()->create([
        'employee_id' => $emp3->getKey(),
        'staff_no' => 'PPKBESUT-INC-03',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2024-01-01',
        'current_basic_salary_sen' => 200000, // RM 2,000
        'status' => EmploymentStatus::Active,
    ]);

    $runAug = PayrollRun::query()->create([
        'year' => 2027,
        'month' => 8,
        'run_type' => PayrollRunType::Regular,
        'status' => PayrollStatus::Draft,
    ]);

    // Apply different increments: job1 +RM200 backdated 2 months (June 2027), job2 +10% future-dated (Sept 2027)
    $result = app(PayrollBulkIncrementService::class)->apply([
        [
            'employment_id' => $job1->getKey(),
            'mode' => 'fixed_rm',
            'value' => 200,
            'reason' => SalaryChangeReason::AnnualIncrement->value,
            'effective_date' => '2027-06-01',
            'generate_arrears' => true,
            'notes' => 'Kenaikan merit A',
        ],
        [
            'employment_id' => $job2->getKey(),
            'mode' => 'percent',
            'value' => 10,
            'reason' => SalaryChangeReason::Promotion->value,
            'effective_date' => '2027-09-01',
            'generate_arrears' => true,
            'notes' => 'Kenaikan pangkat Sept',
        ],
    ], $runAug);

    expect($result['updated'])->toBe(2);
    expect($result['arrears_created'])->toBe(1);
    expect($result['arrears_total_sen'])->toBe(40000); // RM 200 x 2 months (Jun + Jul)

    // Mid-month change for job3 on 16 Aug 2027 (31 days: 15 days at RM 2000, 16 days at RM 2600)
    app(UpdateBasicSalaryAction::class)->execute(
        employment: $job3,
        newAmountSen: 260000,
        effectiveDate: CarbonImmutable::parse('2027-08-16'),
        reason: SalaryChangeReason::Adjustment,
        notes: 'Pelarasan pertengahan bulan',
    );

    $computed = app(PayrollRunnerService::class)->compute($runAug, $admin->getKey());

    $item1 = $computed->items()->where('employment_id', $job1->getKey())->firstOrFail();
    $item2 = $computed->items()->where('employment_id', $job2->getKey())->firstOrFail();
    $item3 = $computed->items()->where('employment_id', $job3->getKey())->firstOrFail();

    expect($item1->basic_salary_sen)->toBe(220000);
    expect($item1->total_allowances_sen)->toBe(40000); // arrears included!
    // Future-dated increment for Sept must NOT leak into Aug!
    expect($item2->basic_salary_sen)->toBe(300000);
    // Mid-month split: round(200000 * 15 / 31) + round(260000 * 16 / 31)
    $expectedMidMonth = (int) round((200000 * 15) / 31) + (int) round((260000 * 16) / 31);
    expect($item3->basic_salary_sen)->toBe($expectedMidMonth);
});

it('supports loan skip, override, full settlement, same-code multi-loan settlement, and safe reopen reversal', function (): void {
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    $admin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();
    $koperasi = DeductionType::query()->where('code', 'KOPERASI')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);

    $emp = Employee::query()->create(['full_name' => 'Kamal Hutang', 'ic_no' => '920404-11-5201', 'date_of_birth' => '1992-04-04']);
    $job = Employment::query()->create([
        'employee_id' => $emp->getKey(),
        'staff_no' => 'PPKBESUT-LN-01',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2024-01-01',
        'current_basic_salary_sen' => 350000,
        'status' => EmploymentStatus::Active,
    ]);

    // Two loans with the SAME deduction type code (KOPERASI) — tests bugfix!
    $loanSkip = EmployeeDeduction::query()->create([
        'employment_id' => $job->getKey(),
        'deduction_type_id' => $koperasi->getKey(),
        'amount_sen' => 10000,
        'is_loan' => true,
        'total_loan_sen' => 50000,
        'remaining_balance_sen' => 50000,
        'effective_from' => '2027-01-01',
        'is_active' => true,
    ]);

    $loanOverride = EmployeeDeduction::query()->create([
        'employment_id' => $job->getKey(),
        'deduction_type_id' => $koperasi->getKey(),
        'amount_sen' => 10000,
        'is_loan' => true,
        'total_loan_sen' => 40000,
        'remaining_balance_sen' => 40000,
        'effective_from' => '2027-01-01',
        'is_active' => true,
    ]);

    $loanSettle = EmployeeDeduction::query()->create([
        'employment_id' => $job->getKey(),
        'deduction_type_id' => $koperasi->getKey(),
        'amount_sen' => 5000,
        'is_loan' => true,
        'total_loan_sen' => 30000,
        'remaining_balance_sen' => 12000,
        'effective_from' => '2027-01-01',
        'is_active' => true,
    ]);

    $ot = OvertimeRequest::query()->create([
        'employment_id' => $job->getKey(),
        'employee_id' => $emp->getKey(),
        'work_date' => '2027-10-12',
        'day_type' => OvertimeDayType::Normal,
        'hours' => 2.0,
        'hourly_rate_sen' => 1000,
        'multiplier_bps' => 150,
        'calculated_amount_sen' => 3000,
        'reason' => 'OT Uji',
        'status' => OvertimeStatus::Approved,
        'reviewed_by' => $admin->getKey(),
        'reviewed_at' => now(),
    ]);

    $run = PayrollRun::query()->create([
        'year' => 2027,
        'month' => 10,
        'run_type' => PayrollRunType::Regular,
        'status' => PayrollStatus::Draft,
    ]);

    PayrollRunLoanOverride::query()->create([
        'payroll_run_id' => $run->getKey(),
        'employee_deduction_id' => $loanSkip->getKey(),
        'action' => LoanOverrideAction::Skip,
        'notes' => 'Cuti bayar bulan ini',
    ]);

    PayrollRunLoanOverride::query()->create([
        'payroll_run_id' => $run->getKey(),
        'employee_deduction_id' => $loanOverride->getKey(),
        'action' => LoanOverrideAction::Override,
        'override_amount_sen' => 15000, // RM 150 instead of RM 100
    ]);

    PayrollRunLoanOverride::query()->create([
        'payroll_run_id' => $run->getKey(),
        'employee_deduction_id' => $loanSettle->getKey(),
        'action' => LoanOverrideAction::Settle,
    ]);

    $runner = app(PayrollRunnerService::class);
    $computed = $runner->compute($run, $admin->getKey());

    $item = $computed->items()->where('employment_id', $job->getKey())->firstOrFail();
    // 0 (skip) + 15000 (override) + 12000 (full settle) = 27000 sen
    expect($item->other_deductions_sen)->toBe(27000);

    $approved = $runner->approve($computed, $admin);
    $locked = $runner->lock($approved);

    $loanSkip->refresh();
    $loanOverride->refresh();
    $loanSettle->refresh();
    $ot->refresh();

    expect($loanSkip->remaining_balance_sen)->toBe(50000); // untouched!
    expect($loanOverride->remaining_balance_sen)->toBe(25000); // 40000 - 15000
    expect($loanSettle->remaining_balance_sen)->toBe(0);
    expect($loanSettle->is_active)->toBeFalse();
    expect($ot->payroll_run_id)->toBe($locked->getKey());

    // Now reopen locked run and verify FULL reversal!
    $reopened = $runner->reopen($locked, $admin, 'Pembetulan elaun staf');
    expect($reopened->status)->toBe(PayrollStatus::Computed);
    expect($reopened->unlock_reason)->toBe('Pembetulan elaun staf');

    $loanSkip->refresh();
    $loanOverride->refresh();
    $loanSettle->refresh();
    $ot->refresh();

    expect($loanSkip->remaining_balance_sen)->toBe(50000);
    expect($loanOverride->remaining_balance_sen)->toBe(40000); // restored!
    expect($loanSettle->remaining_balance_sen)->toBe(12000); // restored!
    expect($loanSettle->is_active)->toBeTrue();
    expect($loanSettle->loan_settled_at)->toBeNull();
    expect($ot->payroll_run_id)->toBeNull();
});

it('clones adjustments without arrears, respects department/toggle run options, reports variance reasons, and imports rows', function (): void {
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    $admin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();
    $dept = Department::query()->where('branch_id', $besut->getKey())->firstOrFail();

    app(BranchContext::class)->setBranch($besut);

    $emp = Employee::query()->create(['full_name' => 'Lina Clone', 'ic_no' => '960606-11-5301', 'date_of_birth' => '1996-06-06']);
    $job = Employment::query()->create([
        'employee_id' => $emp->getKey(),
        'staff_no' => 'PPKBESUT-CL-01',
        'department_id' => $dept->getKey(),
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2024-01-01',
        'current_basic_salary_sen' => 250000,
        'status' => EmploymentStatus::Active,
    ]);

    $runNov = PayrollRun::query()->create([
        'year' => 2027,
        'month' => 11,
        'run_type' => PayrollRunType::Regular,
        'status' => PayrollStatus::Draft,
    ]);

    PayrollAdjustment::query()->create([
        'payroll_run_id' => $runNov->getKey(),
        'employment_id' => $job->getKey(),
        'type' => PayrollLineType::Earning,
        'code' => 'ELAUN_KHAS',
        'label_ms' => 'Elaun Khas',
        'label_en' => 'Special Allowance',
        'amount_sen' => 20000,
        'is_epf_applicable' => true,
        'is_socso_applicable' => true,
        'is_eis_applicable' => true,
        'is_pcb_applicable' => true,
    ]);

    PayrollAdjustment::query()->create([
        'payroll_run_id' => $runNov->getKey(),
        'employment_id' => $job->getKey(),
        'type' => PayrollLineType::Earning,
        'code' => 'TUNGGAKAN',
        'label_ms' => 'Tunggakan Sekali Bayar',
        'label_en' => 'One-Off Arrears',
        'amount_sen' => 10000,
        'is_epf_applicable' => true,
        'is_socso_applicable' => true,
        'is_eis_applicable' => true,
        'is_pcb_applicable' => true,
    ]);

    $runner = app(PayrollRunnerService::class);
    $runNov = $runner->compute($runNov, $admin->getKey());

    $runDec = PayrollRun::query()->create([
        'year' => 2027,
        'month' => 12,
        'run_type' => PayrollRunType::Regular,
        'status' => PayrollStatus::Draft,
        'include_recurring_deductions' => false,
        'selected_department_ids' => [$dept->getKey()],
    ]);

    $copied = $runner->cloneAdjustmentsFromPrevious($runDec);
    expect($copied)->toBe(1); // TUNGGAKAN skipped!

    // Import an extra deduction via PayrollAdjustmentsImport
    $import = new PayrollAdjustmentsImport($runDec);
    $import->collection(new Collection([
        new Collection([
            'staff_no' => $job->staff_no,
            'action_type' => 'deduction',
            'code' => 'ADVANCE',
            'label_ms' => 'Pendahuluan Gaji',
            'label_en' => 'Salary Advance',
            'amount_rm' => '50.00',
        ]),
    ]));
    expect($import->importedAdjustments)->toBe(1);
    expect($import->rowErrors)->toBeEmpty();

    $runDec = $runner->compute($runDec, $admin->getKey());
    $preflight = app(PayrollPreflightService::class)->inspect($runDec);
    expect($preflight['adjustments_count'])->toBe(2);

    $variance = app(PayrollVarianceService::class)->compareWithPrevious($runDec);
    $row = collect($variance['changed_items'])->firstWhere('staff_no', $job->staff_no);
    expect($row)->not->toBeNull();
    expect($row['reasons'])->not->toBeEmpty();
});

it('renders enhanced ListPayrollRuns and ViewPayrollRun pages cleanly', function (): void {
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    $admin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    app(BranchContext::class)->setBranch($besut);

    $run = PayrollRun::query()->create([
        'year' => 2028,
        'month' => 1,
        'run_type' => PayrollRunType::Regular,
        'status' => PayrollStatus::Draft,
    ]);
    app(PayrollRunnerService::class)->compute($run, $admin->getKey());

    $this->actingAs($admin);

    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($besut);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    Livewire::test(ListPayrollRuns::class)
        ->assertSuccessful()
        ->assertSee($run->period_label);

    Livewire::test(ViewPayrollRun::class, ['record' => $run->getKey()])
        ->assertSuccessful()
        ->assertSee($run->period_label);
});
