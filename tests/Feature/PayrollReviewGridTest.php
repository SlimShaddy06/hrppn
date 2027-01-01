<?php

declare(strict_types=1);

use App\Actions\Employee\UpdateBasicSalaryAction;
use App\Enums\EmploymentStatus;
use App\Enums\PayrollLineType;
use App\Enums\PayrollRunType;
use App\Enums\PayrollStatus;
use App\Enums\SalaryChangeReason;
use App\Filament\Pages\PayrollReviewGrid;
use App\Filament\Resources\PayrollRuns\PayrollRunResource;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Employment;
use App\Models\EmploymentType;
use App\Models\PayrollAdjustment;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\Payroll\PayrollReviewGridService;
use App\Services\Payroll\PayrollRunnerService;
use App\Support\BranchContext;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed();
});

it('builds excel-style review grid with increment, dynamic allowances, running totals, and overlooked warnings', function (): void {
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    $admin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);

    $empA = Employee::query()->create(['full_name' => 'Ali Increment', 'ic_no' => '930101-11-6001', 'date_of_birth' => '1993-01-01']);
    $jobA = Employment::query()->create([
        'employee_id' => $empA->getKey(),
        'staff_no' => 'BST-RV-01',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2024-01-01',
        'current_basic_salary_sen' => 200000,
        'status' => EmploymentStatus::Active,
    ]);

    $empB = Employee::query()->create(['full_name' => 'Bila Resigned', 'ic_no' => '930202-11-6002', 'date_of_birth' => '1993-02-02']);
    $jobB = Employment::query()->create([
        'employee_id' => $empB->getKey(),
        'staff_no' => 'BST-RV-02',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2024-01-01',
        'current_basic_salary_sen' => 250000,
        'status' => EmploymentStatus::Terminated,
        'terminated_at' => '2027-08-20',
    ]);

    // Apply salary increment for Ali effective 2027-08-01
    app(UpdateBasicSalaryAction::class)->execute(
        employment: $jobA,
        newAmountSen: 225000,
        effectiveDate: CarbonImmutable::create(2027, 8, 1),
        reason: SalaryChangeReason::AnnualIncrement,
        notes: 'Kenaikan tahunan 2027',
    );

    $run = PayrollRun::query()->create([
        'year' => 2027,
        'month' => 8,
        'run_type' => PayrollRunType::Regular,
        'status' => PayrollStatus::Draft,
    ]);

    PayrollAdjustment::query()->create([
        'branch_id' => $besut->getKey(),
        'payroll_run_id' => $run->getKey(),
        'employment_id' => $jobA->getKey(),
        'type' => PayrollLineType::Earning,
        'code' => 'BONUS_KHAS',
        'label_ms' => 'Bonus Khas',
        'label_en' => 'Special Bonus',
        'amount_sen' => 30000,
        'is_epf_applicable' => false,
        'is_socso_applicable' => false,
        'is_eis_applicable' => false,
        'is_pcb_applicable' => false,
    ]);

    $run = app(PayrollRunnerService::class)->compute($run, $admin->getKey());

    // Create an active staff member AFTER compute so they are detected as missing
    $empC = Employee::query()->create(['full_name' => 'Cik Tercicir', 'ic_no' => '930303-11-6003', 'date_of_birth' => '1993-03-03']);
    Employment::query()->create([
        'employee_id' => $empC->getKey(),
        'staff_no' => 'BST-RV-03',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2027-08-01',
        'current_basic_salary_sen' => 210000,
        'status' => EmploymentStatus::Active,
    ]);

    $service = app(PayrollReviewGridService::class);
    $grid = $service->buildGrid($run);

    $rowA = collect($grid['rows'])->firstWhere('employment_id', $jobA->getKey());
    $rowB = collect($grid['rows'])->firstWhere('employment_id', $jobB->getKey());

    expect($rowA)->not->toBeNull()
        ->and($rowA['old_basic_sen'])->toBe(200000)
        ->and($rowA['new_basic_sen'])->toBe(225000)
        ->and($rowA['increment_sen'])->toBe(25000)
        ->and($rowA['earnings']['BONUS_KHAS'])->toBe(30000)
        ->and($rowA['gross_salary_sen'])->toBe($rowA['new_basic_sen'] + $rowA['total_allowances_all_sen']);

    expect($rowB)->not->toBeNull()
        ->and($rowB['is_left'])->toBeTrue()
        ->and($rowB['terminated_at'])->toBe('20/08/2027');

    // Earning columns dynamically include BONUS_KHAS
    expect(collect($grid['earning_columns'])->pluck('code')->all())->toContain('BONUS_KHAS');

    // Overlooked issues detect unreviewed staff, terminated staff in run, and missing active staff
    $issues = $service->detectOverlookedIssues($run);
    expect($issues['has_blocking'])->toBeTrue()
        ->and($issues['has_warnings'])->toBeTrue()
        ->and(collect($issues['terminated_in_run'])->pluck('staff_no')->all())->toContain('BST-RV-02')
        ->and(collect($issues['missing_active_staff'])->pluck('staff_no')->all())->toContain('BST-RV-03');
});

it('preserves review ticks when recomputed amounts are unchanged and resets when amounts change', function (): void {
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    $admin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);

    $emp = Employee::query()->create(['full_name' => 'Daud HashCheck', 'ic_no' => '920404-11-6004', 'date_of_birth' => '1992-04-04']);
    $job = Employment::query()->create([
        'employee_id' => $emp->getKey(),
        'staff_no' => 'BST-RV-04',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2024-01-01',
        'current_basic_salary_sen' => 230000,
        'status' => EmploymentStatus::Active,
    ]);

    $run = PayrollRun::query()->create([
        'year' => 2027,
        'month' => 9,
        'run_type' => PayrollRunType::Regular,
        'status' => PayrollStatus::Draft,
    ]);

    $runner = app(PayrollRunnerService::class);
    $run = $runner->compute($run, $admin->getKey());

    /** @var PayrollItem $item */
    $item = PayrollItem::query()
        ->where('payroll_run_id', $run->getKey())
        ->where('employment_id', $job->getKey())
        ->firstOrFail();

    $item->update([
        'is_reviewed' => true,
        'reviewed_by' => $admin->getKey(),
        'reviewed_at' => now(),
        'review_note' => 'Semakan betul',
    ]);

    // Recompute without any changes -> review tick must be preserved
    $runner->compute($run, $admin->getKey());
    $recomputedSame = PayrollItem::query()
        ->where('payroll_run_id', $run->getKey())
        ->where('employment_id', $job->getKey())
        ->firstOrFail();

    expect($recomputedSame->is_reviewed)->toBeTrue()
        ->and($recomputedSame->reviewed_by)->toBe($admin->getKey())
        ->and($recomputedSame->review_note)->toBe('Semakan betul');

    // Add an earning adjustment -> amount changes -> review tick must reset
    PayrollAdjustment::query()->create([
        'branch_id' => $besut->getKey(),
        'payroll_run_id' => $run->getKey(),
        'employment_id' => $job->getKey(),
        'type' => PayrollLineType::Earning,
        'code' => 'ELAUN_KHAS',
        'label_ms' => 'Elaun Khas',
        'label_en' => 'Special Allowance',
        'amount_sen' => 15000,
        'is_epf_applicable' => false,
        'is_socso_applicable' => false,
        'is_eis_applicable' => false,
        'is_pcb_applicable' => false,
    ]);

    $runner->computeSingleEmployee($run, $job->getKey(), $admin->getKey());
    $recomputedChanged = PayrollItem::query()
        ->where('payroll_run_id', $run->getKey())
        ->where('employment_id', $job->getKey())
        ->firstOrFail();

    expect($recomputedChanged->is_reviewed)->toBeFalse()
        ->and($recomputedChanged->reviewed_by)->toBeNull();
});

it('allows admin to tick staff one by one and blocks approval until all are ticked', function (): void {
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    $admin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);
    Filament::setTenant($besut, isQuiet: true);
    $this->actingAs($admin);

    $emp = Employee::query()->create(['full_name' => 'Ehsan Livewire', 'ic_no' => '910505-11-6005', 'date_of_birth' => '1991-05-05']);
    $job = Employment::query()->create([
        'employee_id' => $emp->getKey(),
        'staff_no' => 'BST-RV-05',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2024-01-01',
        'current_basic_salary_sen' => 240000,
        'status' => EmploymentStatus::Active,
    ]);

    $run = PayrollRun::query()->create([
        'year' => 2027,
        'month' => 10,
        'run_type' => PayrollRunType::Regular,
        'status' => PayrollStatus::Draft,
    ]);

    $run = app(PayrollRunnerService::class)->compute($run, $admin->getKey());

    $items = PayrollItem::query()->where('payroll_run_id', $run->getKey())->get();
    expect($items)->not->toBeEmpty();

    $component = Livewire::test(PayrollReviewGrid::class)
        ->set('selectedRunId', $run->getKey())
        ->assertOk()
        ->assertSee('Ehsan Livewire');

    // Attempt to approve while unticked -> stays Computed
    $component->call('approveRun');
    expect($run->fresh()->status)->toBe(PayrollStatus::Computed);

    // Tick every staff member one by one
    foreach ($items as $item) {
        $component->call('toggleReview', $item->getKey());
    }

    expect(PayrollItem::query()->where('payroll_run_id', $run->getKey())->where('is_reviewed', false)->count())->toBe(0);

    // Now approval succeeds (defaults to 1-click approve + lock!)
    $component->call('approveRun');
    expect($run->fresh()->status)->toBe(PayrollStatus::Locked);
});

it('creates a new payroll month from the grid modal and hides duplicate resource menu', function (): void {
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    $admin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);
    Filament::setTenant($besut, isQuiet: true);
    $this->actingAs($admin);

    expect(PayrollRunResource::shouldRegisterNavigation())->toBeFalse();

    $component = Livewire::test(PayrollReviewGrid::class)
        ->set('newRunYear', 2028)
        ->set('newRunMonth', 1)
        ->set('newRunType', PayrollRunType::Regular->value)
        ->set('newRunPayDate', '2028-01-31')
        ->call('createMonthRun')
        ->assertOk();

    $created = PayrollRun::query()
        ->where('branch_id', $besut->getKey())
        ->where('year', 2028)
        ->where('month', 1)
        ->first();

    expect($created)->not->toBeNull()
        ->and($created->status)->toBe(PayrollStatus::Computed)
        ->and($component->get('selectedRunId'))->toBe($created->getKey());
});

it('opens salary increment history popup from monthly payroll grid', function (): void {
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    $admin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);
    Filament::setTenant($besut, isQuiet: true);
    $this->actingAs($admin);

    $emp = Employee::query()->create(['full_name' => 'Gani HistoryPopup', 'ic_no' => '900707-11-6007', 'date_of_birth' => '1990-07-07']);
    $job = Employment::query()->create([
        'employee_id' => $emp->getKey(),
        'staff_no' => 'BST-RV-07',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2024-01-01',
        'current_basic_salary_sen' => 200000,
        'status' => EmploymentStatus::Active,
    ]);

    app(UpdateBasicSalaryAction::class)->execute(
        employment: $job,
        newAmountSen: 215000,
        effectiveDate: CarbonImmutable::create(2027, 12, 1),
        reason: SalaryChangeReason::AnnualIncrement,
        notes: 'Kenaikan 2027',
    );

    $run = PayrollRun::query()->create([
        'year' => 2027,
        'month' => 12,
        'run_type' => PayrollRunType::Regular,
        'status' => PayrollStatus::Draft,
    ]);

    $run = app(PayrollRunnerService::class)->compute($run, $admin->getKey());

    Livewire::test(PayrollReviewGrid::class)
        ->set('selectedRunId', $run->getKey())
        ->call('openHistoryModal', $job->getKey())
        ->assertSet('showHistoryModal', true)
        ->assertSee('RM 2,000.00')
        ->assertSee('RM 2,150.00')
        ->assertSee('Kenaikan 2027');
});

it('auto-computes draft payroll items when opening the review grid', function (): void {
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    $admin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);
    Filament::setTenant($besut, isQuiet: true);
    $this->actingAs($admin);

    $emp = Employee::query()->create(['full_name' => 'Farah AutoDraft', 'ic_no' => '950606-11-6006', 'date_of_birth' => '1995-06-06']);
    Employment::query()->create([
        'employee_id' => $emp->getKey(),
        'staff_no' => 'BST-RV-06',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2024-01-01',
        'current_basic_salary_sen' => 260000,
        'status' => EmploymentStatus::Active,
    ]);

    $draftRun = PayrollRun::query()->create([
        'year' => 2027,
        'month' => 11,
        'run_type' => PayrollRunType::Regular,
        'status' => PayrollStatus::Draft,
    ]);

    expect(PayrollItem::query()->where('payroll_run_id', $draftRun->getKey())->count())->toBe(0);

    Livewire::test(PayrollReviewGrid::class)
        ->set('selectedRunId', $draftRun->getKey())
        ->assertOk()
        ->assertSee('Farah AutoDraft');

    expect($draftRun->fresh()->status)->toBe(PayrollStatus::Computed)
        ->and(PayrollItem::query()->where('payroll_run_id', $draftRun->getKey())->count())->toBeGreaterThan(0);
});
