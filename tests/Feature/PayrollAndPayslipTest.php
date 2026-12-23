<?php

declare(strict_types=1);

use App\Enums\EmploymentStatus;
use App\Enums\MaritalStatus;
use App\Enums\PayrollStatus;
use App\Enums\PcbCategory;
use App\Filament\Resources\MyPayslips\Pages\ListMyPayslips;
use App\Models\AllowanceType;
use App\Models\Branch;
use App\Models\DeductionType;
use App\Models\Employee;
use App\Models\EmployeeAllowance;
use App\Models\EmployeeDeduction;
use App\Models\Employment;
use App\Models\EmploymentType;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\Payroll\EisCalculator;
use App\Services\Payroll\EpfCalculator;
use App\Services\Payroll\PayrollRunnerService;
use App\Services\Payroll\PcbCalculator;
use App\Services\Payroll\SocsoCalculator;
use App\Support\BranchContext;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed();
});

it('calculates EPF, SOCSO, EIS, and PCB from database statutory tables', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var EmploymentType $permanent */
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);

    $employee = Employee::query()->create([
        'full_name' => 'Ahmad Statutory',
        'ic_no' => '900101-11-5123',
        'date_of_birth' => '1990-01-01',
        'marital_status' => MaritalStatus::Single,
        'pcb_category' => PcbCategory::Single,
        'epf_employee_rate' => 11,
        'has_zakat' => false,
    ]);

    $employment = Employment::query()->create([
        'employee_id' => $employee->getKey(),
        'staff_no' => 'PPKBESUT-TEST-01',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2024-01-01',
        'current_basic_salary_sen' => 450000, // RM 4,500.00
        'status' => EmploymentStatus::Active,
    ]);

    $periodEnd = CarbonImmutable::createFromDate(2027, 1, 31);

    $epf = app(EpfCalculator::class)->calculate($employment, 450000, $periodEnd);
    $socso = app(SocsoCalculator::class)->calculate($employment, 450000, $periodEnd);
    $eis = app(EisCalculator::class)->calculate($employment, 450000, $periodEnd);
    $pcb = app(PcbCalculator::class)->calculate($employment, 450000, $epf['employee_sen'], 0);

    // 11% of RM 4,500 = RM 495 (49500 sen), 13% employer = RM 585 (58500 sen)
    expect($epf['employee_sen'])->toBe(49500);
    expect($epf['employer_sen'])->toBe(58500);

    // SOCSO / EIS should be non-zero for active staff under 60
    expect($socso['employee_sen'])->toBeGreaterThan(0);
    expect($socso['employer_sen'])->toBeGreaterThan(0);
    expect($eis['employee_sen'])->toBeGreaterThan(0);
    expect($eis['employer_sen'])->toBeGreaterThan(0);

    // PCB for RM 4,500 minus RM 495 EPF minus RM 9,000/12 relief (RM 3,255 chargeable/mo = RM 39,060/yr) > 0
    expect($pcb)->toBeGreaterThan(0);
});

it('computes, approves, and locks payroll runs with allowances, deductions, and lock immutability', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    /** @var EmploymentType $permanent */
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);

    $employee = Employee::query()->create([
        'full_name' => 'Siti Payroll',
        'ic_no' => '920505-11-5222',
        'date_of_birth' => '1992-05-05',
        'pcb_category' => PcbCategory::Single,
        'epf_employee_rate' => 11,
        'has_zakat' => true,
        'zakat_amount_sen' => 5000, // RM 50
    ]);

    $employment = Employment::query()->create([
        'employee_id' => $employee->getKey(),
        'staff_no' => 'PPKBESUT-TEST-02',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2024-01-01',
        'current_basic_salary_sen' => 300000, // RM 3,000.00
        'status' => EmploymentStatus::Active,
    ]);

    /** @var AllowanceType $allowanceType */
    $allowanceType = AllowanceType::query()->where('code', 'COLA')->firstOrFail();
    /** @var DeductionType $deductionType */
    $deductionType = DeductionType::query()->where('code', 'KOPERASI')->firstOrFail();

    EmployeeAllowance::query()->create([
        'employment_id' => $employment->getKey(),
        'allowance_type_id' => $allowanceType->getKey(),
        'amount_sen' => 25000, // RM 250
        'effective_from' => '2026-01-01',
        'is_active' => true,
    ]);

    EmployeeDeduction::query()->create([
        'employment_id' => $employment->getKey(),
        'deduction_type_id' => $deductionType->getKey(),
        'amount_sen' => 10000, // RM 100
        'effective_from' => '2026-01-01',
        'is_active' => true,
    ]);

    $run = PayrollRun::query()->create([
        'year' => 2027,
        'month' => 2,
        'status' => PayrollStatus::Draft,
    ]);

    $service = app(PayrollRunnerService::class);
    $computed = $service->compute($run);

    expect($computed->status)->toBe(PayrollStatus::Computed);

    /** @var PayrollItem|null $item */
    $item = $computed->items()->where('employment_id', $employment->getKey())->first();
    expect($item)->not->toBeNull();
    expect($item->basic_salary_sen)->toBe(300000);
    expect($item->total_allowances_sen)->toBe(25000);
    expect($item->gross_salary_sen)->toBe(325000);
    expect($item->zakat_sen)->toBe(5000);
    expect($item->other_deductions_sen)->toBe(10000);
    expect($item->net_salary_sen)->toBe($item->gross_salary_sen - $item->total_deductions_sen);

    $approved = $service->approve($computed, $besutAdmin);
    expect($approved->status)->toBe(PayrollStatus::Approved);

    $locked = $service->lock($approved);
    expect($locked->status)->toBe(PayrollStatus::Locked);

    expect(fn () => $service->compute($locked))->toThrow(LogicException::class);
    expect(fn () => $service->approve($locked, $besutAdmin))->toThrow(LogicException::class);
});

it('isolates PPN and PPK payroll management and statutory table access', function (): void {
    /** @var Branch $ppn */
    $ppn = Branch::query()->where('code', 'PPN')->firstOrFail();
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var Branch $kemaman */
    $kemaman = Branch::query()->where('code', 'PPKKEMAMAN')->firstOrFail();

    /** @var User $superAdmin */
    $superAdmin = User::query()->where('email', 'superadmin@ppn.test')->firstOrFail();
    /** @var User $hrPpn */
    $hrPpn = User::query()->where('email', 'hrppn@ppn.test')->firstOrFail();
    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    /** @var User $kemamanAdmin */
    $kemamanAdmin = User::query()->where('email', 'admin.kmn@ppn.test')->firstOrFail();

    // Statutory rate tables belong strictly to Admin Sistem
    $this->actingAs($superAdmin)->get("/admin/{$ppn->code}/statutory-rate-tables")->assertOk();
    $this->actingAs($hrPpn)->get("/admin/{$ppn->code}/statutory-rate-tables")->assertForbidden();
    $this->actingAs($besutAdmin)->get("/admin/{$besut->code}/statutory-rate-tables")->assertForbidden();

    // HR PPN manages PPN payroll only (cannot access PPKBesut payroll)
    $this->actingAs($hrPpn)->get("/admin/{$ppn->code}/payroll-runs")->assertOk();
    $this->actingAs($hrPpn)->get("/admin/{$besut->code}/payroll-runs")->assertNotFound();

    // HR PPK Besut manages PPKBESUT payroll only (cannot access PPN or PPKKemaman payroll)
    $this->actingAs($besutAdmin)->get("/admin/{$besut->code}/payroll-runs")->assertOk();
    $this->actingAs($besutAdmin)->get("/admin/{$kemaman->code}/payroll-runs")->assertNotFound();
    $this->actingAs($besutAdmin)->get("/admin/{$ppn->code}/payroll-runs")->assertNotFound();

    // Kemaman admin cannot print a Besut payslip
    app(BranchContext::class)->setBranch($besut);
    /** @var PayrollItem $besutItem */
    $besutItem = PayrollItem::query()->firstOrFail();

    $this->actingAs($kemamanAdmin)
        ->get(route('payroll.payslip.print', $besutItem))
        ->assertForbidden();
});

it('allows standard staff to view and print only their own approved or locked payslips', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    /** @var User $staffUser */
    $staffUser = User::query()->where('email', 'staf.bst@ppn.test')->firstOrFail();
    /** @var EmploymentType $permanent */
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);

    /** @var Employee $ownEmployee */
    $ownEmployee = Employee::query()->where('user_id', $staffUser->getKey())->firstOrFail();
    /** @var PayrollItem $ownPublishedItem */
    $ownPublishedItem = PayrollItem::query()
        ->where('employee_id', $ownEmployee->getKey())
        ->whereHas('payrollRun', fn ($q) => $q->whereIn('status', [PayrollStatus::Approved->value, PayrollStatus::Locked->value]))
        ->firstOrFail();

    // Create another Besut employee not belonging to $staffUser
    $otherEmployee = Employee::query()->create(['full_name' => 'Rakan Sekerja Besut', 'ic_no' => '930808-11-5333']);
    Employment::query()->create([
        'employee_id' => $otherEmployee->getKey(),
        'staff_no' => 'PPKBESUT-OTHER-01',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2024-01-01',
        'current_basic_salary_sen' => 280000,
        'status' => EmploymentStatus::Active,
    ]);

    // Compute a future Computed (unpublished) run
    $unpublishedRun = PayrollRun::query()->create([
        'year' => 2027,
        'month' => 3,
        'status' => PayrollStatus::Draft,
    ]);
    $unpublishedRun = app(PayrollRunnerService::class)->compute($unpublishedRun);

    /** @var PayrollItem $ownUnpublishedItem */
    $ownUnpublishedItem = $unpublishedRun->items()->where('employee_id', $ownEmployee->getKey())->firstOrFail();
    /** @var PayrollItem $otherUnpublishedItem */
    $otherUnpublishedItem = $unpublishedRun->items()->where('employee_id', $otherEmployee->getKey())->firstOrFail();

    // Standard staff cannot access admin payroll runs or allowance config
    $this->actingAs($staffUser)->get("/admin/{$besut->code}/payroll-runs")->assertForbidden();
    $this->actingAs($staffUser)->get("/admin/{$besut->code}/allowance-types")->assertForbidden();

    // Standard staff can access My Payslips table and see ONLY their own published item
    $this->actingAs($staffUser)->get("/admin/{$besut->code}/my-payslips")->assertOk();

    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($besut);
    app(BranchContext::class)->setBranch($besut);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    Livewire::test(ListMyPayslips::class)
        ->assertCanSeeTableRecords([$ownPublishedItem])
        ->assertCanNotSeeTableRecords([$ownUnpublishedItem, $otherUnpublishedItem]);

    // Can print own approved/locked payslip (with full IC unmasked and new layout)
    $printResponse = $this->actingAs($staffUser)
        ->get(route('payroll.payslip.print', $ownPublishedItem))
        ->assertOk()
        ->assertSee($ownEmployee->full_name)
        ->assertSee('PENYATA GAJI / PAYSLIP')
        ->assertSee('Jadual KWSP')
        ->assertSee('RINGKASAN CARUMAN MAJIKAN & REKOD CUTI')
        ->assertSee('GAJI BERSIH DIBAYAR (NET PAY)');

    if ($ownEmployee->ic_no !== null) {
        $printResponse->assertSee($ownEmployee->ic_no)
            ->assertDontSee($ownEmployee->masked_ic);
    }

    // Cannot print own unapproved (Computed) payslip or colleague's payslip
    $this->actingAs($staffUser)
        ->get(route('payroll.payslip.print', $ownUnpublishedItem))
        ->assertForbidden();

    $this->actingAs($staffUser)
        ->get(route('payroll.payslip.print', $otherUnpublishedItem))
        ->assertForbidden();

    // HR PPK Besut CAN preview/print any Besut payslip (including Computed before approval)
    $this->actingAs($besutAdmin)
        ->get(route('payroll.payslip.print', $otherUnpublishedItem))
        ->assertOk()
        ->assertSee($otherEmployee->full_name);
});
