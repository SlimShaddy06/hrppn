<?php

declare(strict_types=1);

use App\Actions\Employee\BulkAnnualIncrementAction;
use App\Enums\CalculationType;
use App\Enums\EmploymentStatus;
use App\Enums\OvertimeDayType;
use App\Enums\OvertimeStatus;
use App\Enums\PayrollLineType;
use App\Enums\PayrollRunType;
use App\Enums\PayrollStatus;
use App\Models\Branch;
use App\Models\DeductionType;
use App\Models\Employee;
use App\Models\EmployeeDeduction;
use App\Models\Employment;
use App\Models\EmploymentType;
use App\Models\OvertimeRequest;
use App\Models\PayrollAdjustment;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\SalaryHistory;
use App\Models\User;
use App\Services\Payroll\PayrollRunnerService;
use App\Services\Payroll\PayrollVarianceService;
use App\Support\BranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed();
});

it('computes prorated salary, approved overtime (EPF-exempt), minimum wage warning, and auto-settles loans on lock', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    /** @var EmploymentType $permanent */
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();
    /** @var DeductionType $koperasi */
    $koperasi = DeductionType::query()->where('code', 'KOPERASI')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);

    // Mid-month joiner with RM 1,500 basic (triggers min wage warning < RM 1,700)
    $employee = Employee::query()->create([
        'full_name' => 'Zul MidMonth',
        'ic_no' => '950401-11-5555',
        'date_of_birth' => '1995-04-01',
    ]);

    $employment = Employment::query()->create([
        'employee_id' => $employee->getKey(),
        'staff_no' => 'PPKBESUT-ADV-01',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2027-04-16',
        'current_basic_salary_sen' => 150000, // RM 1,500
        'status' => EmploymentStatus::Active,
    ]);

    // Installment loan with RM 180 remaining balance and RM 150 monthly installment -> after 1st lock RM 30 left, 2nd lock RM 0 & settled
    $loan = EmployeeDeduction::query()->create([
        'employment_id' => $employment->getKey(),
        'deduction_type_id' => $koperasi->getKey(),
        'amount_sen' => 15000,
        'is_loan' => true,
        'total_loan_sen' => 30000,
        'remaining_balance_sen' => 18000,
        'effective_from' => '2027-04-01',
        'is_active' => true,
    ]);

    $otRequest = OvertimeRequest::query()->create([
        'employment_id' => $employment->getKey(),
        'employee_id' => $employee->getKey(),
        'work_date' => '2027-04-20',
        'day_type' => OvertimeDayType::Normal,
        'hours' => 4.0,
        'hourly_rate_sen' => 721,
        'multiplier_bps' => 150,
        'calculated_amount_sen' => 4327,
        'reason' => 'Tugasan akhir bulan',
        'status' => OvertimeStatus::Approved,
        'reviewed_by' => $besutAdmin->getKey(),
        'reviewed_at' => now(),
    ]);

    $runApril = PayrollRun::query()->create([
        'year' => 2027,
        'month' => 4,
        'run_type' => PayrollRunType::Regular,
        'status' => PayrollStatus::Draft,
    ]);

    $runner = app(PayrollRunnerService::class);
    $runner->dispatchBatch($runApril, $besutAdmin->getKey());
    $runApril->refresh();

    expect($runApril->status)->toBe(PayrollStatus::Computed);
    expect($runApril->batch_id)->not->toBeNull();

    /** @var PayrollItem $aprilItem */
    $aprilItem = $runApril->items()->where('employment_id', $employment->getKey())->firstOrFail();

    // 15 of 30 days = RM 750.00 (75000 sen)
    expect($aprilItem->basic_salary_sen)->toBe(75000);
    expect($aprilItem->prorate_ratio)->toBe(0.5);
    expect($aprilItem->overtime_sen)->toBe(4327);
    expect($aprilItem->gross_salary_sen)->toBe(75000 + 4327);
    expect($aprilItem->has_minimum_wage_warning)->toBeTrue();
    // EPF only on basic 75,000 sen (11% = 8,250 -> rounded up to RM 83 = 8300 sen), NOT on OT
    expect($aprilItem->epf_employee_sen)->toBe(8300);
    expect($aprilItem->other_deductions_sen)->toBe(15000);

    $runApril = $runner->approve($runApril, $besutAdmin);
    $runApril = $runner->lock($runApril);

    $loan->refresh();
    $otRequest->refresh();
    expect($loan->remaining_balance_sen)->toBe(3000); // 180 - 150 = RM 30
    expect($loan->is_active)->toBeTrue();
    expect($otRequest->payroll_run_id)->toBe($runApril->getKey());

    // May payroll run: deducts only remaining RM 30 and auto-completes loan!
    $runMay = PayrollRun::query()->create([
        'year' => 2027,
        'month' => 5,
        'run_type' => PayrollRunType::Regular,
        'status' => PayrollStatus::Draft,
    ]);
    $runMay = $runner->compute($runMay, $besutAdmin->getKey());

    /** @var PayrollItem $mayItem */
    $mayItem = $runMay->items()->where('employment_id', $employment->getKey())->firstOrFail();
    expect($mayItem->other_deductions_sen)->toBe(3000);

    $runMay = $runner->approve($runMay, $besutAdmin);
    $runner->lock($runMay);

    $loan->refresh();
    expect($loan->remaining_balance_sen)->toBe(0);
    expect($loan->is_active)->toBeFalse();
    expect($loan->loan_settled_at)->not->toBeNull();

    // Variance report May vs April
    $variance = app(PayrollVarianceService::class)->compareWithPrevious($runMay);
    expect($variance['previous_run']?->getKey())->toBe($runApril->getKey());
    expect($variance['summary']['gross_diff_sen'])->toBe($runMay->total_gross_sen - $runApril->total_gross_sen);
    expect(collect($variance['changed_items'])->pluck('staff_no'))->toContain($employment->staff_no);
});

it('processes off-cycle bonus payroll runs and bulk annual salary increments', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    /** @var EmploymentType $permanent */
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);

    $employee = Employee::query()->create([
        'full_name' => 'Farah Bonus',
        'ic_no' => '910909-11-5666',
        'date_of_birth' => '1991-09-09',
    ]);

    $employment = Employment::query()->create([
        'employee_id' => $employee->getKey(),
        'staff_no' => 'PPKBESUT-ADV-02',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2024-01-01',
        'current_basic_salary_sen' => 400000,
        'status' => EmploymentStatus::Active,
    ]);

    // Bulk annual increment (+5%)
    $updatedCount = app(BulkAnnualIncrementAction::class)->execute(
        employments: collect([$employment]),
        mode: CalculationType::PercentOfBasic,
        value: 500, // 5.00%
        effectiveDate: CarbonImmutable::parse('2027-06-01'),
        notes: 'Kenaikan tahunan 2027',
    );

    expect($updatedCount)->toBe(1);
    $employment->refresh();
    expect($employment->current_basic_salary_sen)->toBe(420000);
    expect(SalaryHistory::query()->where('employment_id', $employment->getKey())->count())->toBe(1);

    // Off-cycle bonus run in the same month as a regular run
    $bonusRun = PayrollRun::query()->create([
        'year' => 2027,
        'month' => 6,
        'run_type' => PayrollRunType::Bonus,
        'status' => PayrollStatus::Draft,
    ]);

    PayrollAdjustment::query()->create([
        'payroll_run_id' => $bonusRun->getKey(),
        'employment_id' => $employment->getKey(),
        'type' => PayrollLineType::Earning,
        'code' => 'BONUS',
        'label_ms' => 'Bonus Tahunan',
        'label_en' => 'Annual Bonus',
        'amount_sen' => 200000,
        'is_epf_applicable' => true,
        'is_socso_applicable' => false,
        'is_eis_applicable' => false,
        'is_pcb_applicable' => true,
    ]);

    $computedBonus = app(PayrollRunnerService::class)->compute($bonusRun, $besutAdmin->getKey());
    expect($computedBonus->total_employees)->toBe(1);

    /** @var PayrollItem $bonusItem */
    $bonusItem = $computedBonus->items()->firstOrFail();
    expect($bonusItem->basic_salary_sen)->toBe(0);
    expect($bonusItem->gross_salary_sen)->toBe(200000);
    expect($bonusItem->epf_employee_sen)->toBe(22000);
    expect($bonusItem->socso_employee_sen)->toBe(0);
});

it('isolates overtime requests across branches', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var Branch $kemaman */
    $kemaman = Branch::query()->where('code', 'PPKKEMAMAN')->firstOrFail();
    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    /** @var User $kemamanAdmin */
    $kemamanAdmin = User::query()->where('email', 'admin.kmn@ppn.test')->firstOrFail();

    $this->actingAs($besutAdmin)->get("/admin/{$besut->code}/overtime-requests")->assertOk();
    $this->actingAs($kemamanAdmin)->get("/admin/{$besut->code}/overtime-requests")->assertNotFound();
    $this->actingAs($kemamanAdmin)->get("/admin/{$kemaman->code}/overtime-requests")->assertOk();
});
