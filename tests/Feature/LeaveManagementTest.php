<?php

declare(strict_types=1);

use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\LeaveStatus;
use App\Enums\PayrollStatus;
use App\Filament\Resources\LeaveApplications\Pages\CreateLeaveApplication;
use App\Filament\Resources\LeaveApplications\Pages\ListLeaveApplications;
use App\Filament\Resources\LeaveEntitlements\LeaveEntitlementResource;
use App\Filament\Resources\LeaveEntitlements\Pages\ListLeaveEntitlements;
use App\Filament\Resources\MyLeaves\MyLeaveResource;
use App\Filament\Resources\MyLeaves\Pages\CreateMyLeave;
use App\Filament\Resources\MyLeaves\Pages\ListMyLeaves;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Employment;
use App\Models\EmploymentType;
use App\Models\LeaveApplication;
use App\Models\LeaveBalanceAdjustment;
use App\Models\LeaveEntitlement;
use App\Models\LeaveType;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\PublicHoliday;
use App\Models\User;
use App\Services\Leave\LeaveApplicationService;
use App\Services\Leave\LeaveDayCalculator;
use App\Services\Leave\LeaveEntitlementService;
use App\Services\Payroll\PayrollRunnerService;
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

it('calculates working leave days excluding Terengganu rest days and public holidays', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);
    /** @var LeaveType $annual */
    $annual = LeaveType::query()->where('code', 'AL')->firstOrFail();

    // Pick a known non-holiday week: Sun 2027-03-07 to Thu 2027-03-11 (5 Terengganu working days)
    // Add one branch public holiday on Tue 2027-03-09 -> expect 4 working days
    PublicHoliday::query()->create([
        'branch_id' => $besut->getKey(),
        'state_code' => 'TRG',
        'name_ms' => 'Cuti Khas PPK Besut',
        'name_en' => 'PPK Besut Special Holiday',
        'date' => '2027-03-09',
        'is_recurring' => false,
        'is_active' => true,
    ]);

    $calculator = app(LeaveDayCalculator::class);

    // Sun 2027-03-07 -> Sat 2027-03-13: 7 calendar days - 2 rest days (Fri/Sat) - 1 holiday = 4 working days
    $days = $calculator->calculateDays(
        $besut,
        $annual,
        CarbonImmutable::parse('2027-03-07'),
        CarbonImmutable::parse('2027-03-13'),
    );
    expect($days)->toBe(4.0);

    // Half-day on single working day (Sun 2027-03-07) -> 0.5 days
    $halfDay = $calculator->calculateDays(
        $besut,
        $annual,
        CarbonImmutable::parse('2027-03-07'),
        CarbonImmutable::parse('2027-03-07'),
        isHalfDay: true,
    );
    expect($halfDay)->toBe(0.5);

    // Selecting only Friday/Saturday returns 0.0 working days
    $weekendOnly = $calculator->calculateDays(
        $besut,
        $annual,
        CarbonImmutable::parse('2027-03-12'),
        CarbonImmutable::parse('2027-03-13'),
    );
    expect($weekendOnly)->toBe(0.0);
});

it('resolves service-year leave policies, audits manual balance adjustments, and carries forward year-end balances', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    /** @var EmploymentType $permanent */
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);

    $employee = Employee::query()->create([
        'full_name' => 'Senior Staff Leave',
        'ic_no' => '860101-11-5001',
        'gender' => Gender::Male,
    ]);

    // Joined 6+ years ago in 2020 -> >=5 service years tier = 20 annual leave days
    $employment = Employment::query()->create([
        'employee_id' => $employee->getKey(),
        'staff_no' => 'PPKBESUT-LV-01',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2020-01-01',
        'current_basic_salary_sen' => 350000,
        'status' => EmploymentStatus::Active,
    ]);

    $entitlementService = app(LeaveEntitlementService::class);
    $entitlementService->ensureYearEntitlements($employment, 2027);

    /** @var LeaveType $annual */
    $annual = LeaveType::query()->where('code', 'AL')->firstOrFail();
    /** @var LeaveEntitlement $entitlement */
    $entitlement = LeaveEntitlement::query()
        ->where('employment_id', $employment->getKey())
        ->where('leave_type_id', $annual->getKey())
        ->where('year', 2027)
        ->firstOrFail();

    expect($entitlement->entitled_days)->toBe(20.0);
    expect($entitlement->available_days)->toBe(20.0);

    // Adjust balance by +2.0 days with audit log
    $adjusted = $entitlementService->adjustBalance($entitlement, 2.0, 'Cuti Gantian Tambahan', $besutAdmin);
    expect($adjusted->adjusted_days)->toBe(2.0);
    expect($adjusted->available_days)->toBe(22.0);

    $audit = LeaveBalanceAdjustment::query()->where('leave_entitlement_id', $entitlement->getKey())->first();
    expect($audit)->not->toBeNull();
    expect($audit->reason)->toBe('Cuti Gantian Tambahan');

    // Year-end carry forward into 2028 capped at max_carry_forward_days = 5.0
    $entitlementService->carryForwardYearEnd($besut, 2027, 2028);

    /** @var LeaveEntitlement $nextYear */
    $nextYear = LeaveEntitlement::query()
        ->where('employment_id', $employment->getKey())
        ->where('leave_type_id', $annual->getKey())
        ->where('year', 2028)
        ->firstOrFail();

    expect($nextYear->carried_forward_days)->toBe(5.0);
    expect($nextYear->available_days)->toBe(25.0);
});

it('enforces leave application lifecycle, overlaps, medical cert requirement, and balance updates', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    /** @var EmploymentType $permanent */
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);

    $employee = Employee::query()->create([
        'full_name' => 'Applicant Besut',
        'ic_no' => '950505-11-5055',
        'gender' => Gender::Female,
    ]);
    $employment = Employment::query()->create([
        'employee_id' => $employee->getKey(),
        'staff_no' => 'PPKBESUT-LV-02',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2025-01-01',
        'current_basic_salary_sen' => 280000,
        'status' => EmploymentStatus::Active,
    ]);

    /** @var LeaveType $annual */
    $annual = LeaveType::query()->where('code', 'AL')->firstOrFail();
    /** @var LeaveType $mc */
    $mc = LeaveType::query()->where('code', 'MC')->firstOrFail();

    $appService = app(LeaveApplicationService::class);

    // Medical leave requires supporting document
    expect(fn () => $appService->submit(
        employment: $employment,
        leaveTypeId: $mc->getKey(),
        startDate: CarbonImmutable::parse('2027-04-04'),
        endDate: CarbonImmutable::parse('2027-04-04'),
        reason: 'Demam',
    ))->toThrow(LogicException::class);

    // Submit 2 days Annual Leave (Sun 2027-04-04 to Mon 2027-04-05)
    $app = $appService->submit(
        employment: $employment,
        leaveTypeId: $annual->getKey(),
        startDate: CarbonImmutable::parse('2027-04-04'),
        endDate: CarbonImmutable::parse('2027-04-05'),
        reason: 'Cuti Keluarga',
    );
    expect($app->status)->toBe(LeaveStatus::Pending);
    expect($app->days_count)->toBe(2.0);

    /** @var LeaveEntitlement $ent */
    $ent = LeaveEntitlement::query()
        ->where('employment_id', $employment->getKey())
        ->where('leave_type_id', $annual->getKey())
        ->where('year', 2027)
        ->firstOrFail();
    expect($ent->pending_days)->toBe(2.0);
    expect($ent->available_days)->toBe(14.0); // 16.0 - 2.0 pending

    // Overlapping application throws
    expect(fn () => $appService->submit(
        employment: $employment,
        leaveTypeId: $annual->getKey(),
        startDate: CarbonImmutable::parse('2027-04-05'),
        endDate: CarbonImmutable::parse('2027-04-06'),
        reason: 'Bertindih',
    ))->toThrow(LogicException::class);

    // Approve -> moves 2.0 from pending_days to used_days
    $approved = $appService->approve($app, $besutAdmin, 'Diluluskan');
    expect($approved->status)->toBe(LeaveStatus::Approved);

    $ent->refresh();
    expect($ent->pending_days)->toBe(0.0);
    expect($ent->used_days)->toBe(2.0);
    expect($ent->available_days)->toBe(14.0);

    // Cancel approved leave -> restores used_days back to 0.0
    $cancelled = $appService->cancel($approved, $besutAdmin);
    expect($cancelled->status)->toBe(LeaveStatus::Cancelled);
    $ent->refresh();
    expect($ent->used_days)->toBe(0.0);
    expect($ent->available_days)->toBe(16.0);
});

it('deducts approved unpaid leave automatically in monthly payroll run', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    /** @var EmploymentType $permanent */
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);

    $employee = Employee::query()->create(['full_name' => 'Unpaid Leave Worker', 'ic_no' => '930303-11-5033']);
    $employment = Employment::query()->create([
        'employee_id' => $employee->getKey(),
        'staff_no' => 'PPKBESUT-UL-01',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2024-01-01',
        'current_basic_salary_sen' => 220000, // RM 2,200
        'status' => EmploymentStatus::Active,
    ]);

    /** @var LeaveType $unpaid */
    $unpaid = LeaveType::query()->where('code', 'UL')->firstOrFail();

    // May 2027: Apply 2 working days Unpaid Leave (Sun 2027-05-02 to Mon 2027-05-03; 2027-05-01 is Saturday rest day)
    $appService = app(LeaveApplicationService::class);
    $ulApp = $appService->submit(
        employment: $employment,
        leaveTypeId: $unpaid->getKey(),
        startDate: CarbonImmutable::parse('2027-05-02'),
        endDate: CarbonImmutable::parse('2027-05-03'),
        reason: 'Cuti Tanpa Gaji Kecemasan',
    );
    $appService->approve($ulApp, $besutAdmin, 'Sah');

    $run = PayrollRun::query()->create([
        'year' => 2027,
        'month' => 5,
        'status' => PayrollStatus::Draft,
    ]);

    $computed = app(PayrollRunnerService::class)->compute($run);
    /** @var PayrollItem $item */
    $item = $computed->items()->with('lines')->where('employment_id', $employment->getKey())->firstOrFail();

    $unpaidLine = $item->lines->firstWhere('code', 'UNPAID_LEAVE');
    expect($unpaidLine)->not->toBeNull();
    expect($unpaidLine->amount_sen)->toBeGreaterThan(0);
    expect($item->other_deductions_sen)->toBeGreaterThanOrEqual($unpaidLine->amount_sen);
});

it('isolates PPN, PPK, and Staff access across leave management resources', function (): void {
    /** @var Branch $ppn */
    $ppn = Branch::query()->where('code', 'PPN')->firstOrFail();
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();

    /** @var User $hrPpn */
    $hrPpn = User::query()->where('email', 'hrppn@ppn.test')->firstOrFail();
    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    /** @var User $staffUser */
    $staffUser = User::query()->where('email', 'staf.bst@ppn.test')->firstOrFail();
    /** @var EmploymentType $permanent */
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);
    /** @var Employee $ownEmployee */
    $ownEmployee = Employee::query()->where('user_id', $staffUser->getKey())->firstOrFail();
    /** @var LeaveApplication $ownLeave */
    $ownLeave = LeaveApplication::query()->where('employee_id', $ownEmployee->getKey())->firstOrFail();

    // Create colleague leave application in Besut
    $otherEmp = Employee::query()->create(['full_name' => 'Rakan Cuti Besut', 'ic_no' => '940909-11-5099']);
    $otherEmployment = Employment::query()->create([
        'employee_id' => $otherEmp->getKey(),
        'staff_no' => 'PPKBESUT-LV-99',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2025-01-01',
        'current_basic_salary_sen' => 250000,
        'status' => EmploymentStatus::Active,
    ]);
    /** @var LeaveType $annual */
    $annual = LeaveType::query()->where('code', 'AL')->firstOrFail();
    $otherLeave = app(LeaveApplicationService::class)->submit(
        employment: $otherEmployment,
        leaveTypeId: $annual->getKey(),
        startDate: CarbonImmutable::parse('2027-06-06'),
        endDate: CarbonImmutable::parse('2027-06-06'),
        reason: 'Cuti Rakan',
    );

    // PPN isolation vs PPK
    $this->actingAs($hrPpn)->get("/admin/{$ppn->code}/leave-applications")->assertOk();
    $this->actingAs($hrPpn)->get("/admin/{$besut->code}/leave-applications")->assertNotFound();

    // Besut admin accesses Besut leave management, not PPN
    $this->actingAs($besutAdmin)->get("/admin/{$besut->code}/leave-applications")->assertOk();
    $this->actingAs($besutAdmin)->get("/admin/{$ppn->code}/leave-applications")->assertNotFound();

    // Staff cannot access admin leave pages
    $this->actingAs($staffUser)->get("/admin/{$besut->code}/leave-types")->assertForbidden();
    $this->actingAs($staffUser)->get("/admin/{$besut->code}/leave-entitlements")->assertForbidden();
    $this->actingAs($staffUser)->get("/admin/{$besut->code}/leave-applications")->assertForbidden();

    // Staff CAN access My Leave & Leave Calendar, seeing ONLY own records
    $this->actingAs($staffUser)->get("/admin/{$besut->code}/my-leaves")->assertOk();
    $this->actingAs($staffUser)->get("/admin/{$besut->code}/leave-calendar")->assertOk();

    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($besut);
    app(BranchContext::class)->setBranch($besut);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    Livewire::test(ListMyLeaves::class)
        ->assertCanSeeTableRecords([$ownLeave])
        ->assertCanNotSeeTableRecords([$otherLeave]);

    // Admin leave entitlements defaults to Annual Leave (AL) tab so the table is clean (1 row per staff)
    $this->actingAs($besutAdmin)->get("/admin/{$besut->code}/leave-entitlements")->assertOk();

    /** @var LeaveType $mc */
    $mc = LeaveType::query()->where('code', 'MC')->firstOrFail();
    $alRecord = LeaveEntitlement::query()->where('leave_type_id', $annual->getKey())->where('year', (int) now()->year)->firstOrFail();
    $mcRecord = LeaveEntitlement::query()->where('leave_type_id', $mc->getKey())->where('year', (int) now()->year)->firstOrFail();

    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());
    $this->actingAs($besutAdmin);

    Livewire::test(ListLeaveEntitlements::class)
        ->assertCanSeeTableRecords([$alRecord])
        ->assertCanNotSeeTableRecords([$mcRecord])
        ->set('activeTab', 'all')
        ->assertCanSeeTableRecords([$alRecord, $mcRecord]);
});

it('lets HR admin record staff leave or replacement days using date pickers and notes instead of +/- numbers', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);

    /** @var LeaveType $annual */
    $annual = LeaveType::query()->where('code', 'AL')->firstOrFail();
    /** @var EmploymentType $permanent */
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    $employee = Employee::query()->create(['full_name' => 'Farid Mudah Cuti', 'ic_no' => '940101-11-5001']);
    $employment = Employment::query()->create([
        'employee_id' => $employee->getKey(),
        'staff_no' => 'PPKBESUT-ENT-01',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2020-01-01',
        'current_basic_salary_sen' => 300000,
        'status' => EmploymentStatus::Active,
    ]);

    $year = (int) now()->year;
    app(LeaveEntitlementService::class)->ensureYearEntitlements($employment, $year);

    /** @var LeaveEntitlement $entitlement */
    $entitlement = LeaveEntitlement::query()
        ->where('employment_id', $employment->getKey())
        ->where('leave_type_id', $annual->getKey())
        ->where('year', $year)
        ->firstOrFail();

    $initialAvailable = $entitlement->available_days;

    // Pick a guaranteed Sun-Mon pair (working days in Terengganu)
    $sunday = CarbonImmutable::createFromDate($year, 3, 1)->next(CarbonImmutable::SUNDAY);
    $monday = $sunday->addDay();

    $this->actingAs($besutAdmin);
    Filament::setTenant($besut);
    app(BranchContext::class)->setBranch($besut);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    // 1. Deduct leave by setting start_date & end_date + notes
    Livewire::test(ListLeaveEntitlements::class)
        ->callTableAction('adjust', $entitlement, data: [
            'mode' => 'deduct',
            'start_date' => $sunday->toDateString(),
            'end_date' => $monday->toDateString(),
            'is_half_day' => false,
            'reason' => 'Cuti balik kampung bersama keluarga',
        ])
        ->assertHasNoTableActionErrors();

    $entitlement->refresh();
    expect($entitlement->used_days)->toBe(2.0);
    expect($entitlement->available_days)->toBe(round($initialAvailable - 2.0, 1));

    $recordedApp = LeaveApplication::query()
        ->where('employment_id', $employment->getKey())
        ->where('leave_type_id', $annual->getKey())
        ->where('reason', 'Cuti balik kampung bersama keluarga')
        ->first();

    expect($recordedApp)->not->toBeNull();
    expect($recordedApp?->status)->toBe(LeaveStatus::Approved);
    expect($recordedApp?->days_count)->toBe(2.0);

    // 2. Add replacement leave by picking date + notes (no +/- needed)
    $friday = $sunday->subDays(2);
    Livewire::test(ListLeaveEntitlements::class)
        ->callTableAction('adjust', $entitlement, data: [
            'mode' => 'add',
            'start_date' => $friday->toDateString(),
            'end_date' => $friday->toDateString(),
            'is_half_day' => false,
            'reason' => 'Kerja lebih masa program PPK',
        ])
        ->assertHasNoTableActionErrors();

    $entitlement->refresh();
    expect($entitlement->adjusted_days)->toBe(1.0);
    expect($entitlement->available_days)->toBe(round($initialAvailable - 1.0, 1));

    $audit = LeaveBalanceAdjustment::query()
        ->where('leave_entitlement_id', $entitlement->getKey())
        ->latest('id')
        ->first();

    expect($audit)->not->toBeNull();
    expect($audit?->adjusted_days)->toBe(1.0);
    expect($audit?->reason)->toContain('Kerja lebih masa program PPK');

    // 3. Clicking View Records shows when the staff took leave, why, status, and adjustments
    $historyLivewire = Livewire::test(ListLeaveEntitlements::class)
        ->assertTableActionVisible('history', $entitlement)
        ->mountTableAction('history', $entitlement);

    $modalHtml = $historyLivewire->instance()->getMountedAction()?->getModalContent()?->render() ?? '';
    expect($modalHtml)
        ->toContain($sunday->format('d/m/Y'))
        ->toContain($monday->format('d/m/Y'))
        ->toContain('Cuti balik kampung bersama keluarga')
        ->toContain('Kerja lebih masa program PPK');

    // 4. Previous year filter and year-end carry forward header action work cleanly
    $prevYear = $year - 1;
    app(LeaveEntitlementService::class)->ensureYearEntitlements($employment, $prevYear);
    $prevEnt = LeaveEntitlement::query()
        ->where('employment_id', $employment->getKey())
        ->where('leave_type_id', $annual->getKey())
        ->where('year', $prevYear)
        ->firstOrFail();

    expect(LeaveEntitlementResource::yearFilterOptions())->toHaveKey((string) $prevYear);

    Livewire::test(ListLeaveEntitlements::class)
        ->filterTable('year', (string) $prevYear)
        ->assertCanSeeTableRecords([$prevEnt])
        ->assertCanNotSeeTableRecords([$entitlement])
        ->callAction('carry_forward', data: [
            'from_year' => (string) $year,
            'to_year' => (string) ($year + 1),
        ])
        ->assertHasNoActionErrors();

    $nextYearEnt = LeaveEntitlement::query()
        ->where('employment_id', $employment->getKey())
        ->where('leave_type_id', $annual->getKey())
        ->where('year', $year + 1)
        ->first();

    expect($nextYearEnt)->not->toBeNull();
    expect($nextYearEnt?->carried_forward_days)->toBe(5.0);

    // 5. Auto initialize_year button is hidden; manual entitlement entry works cleanly
    Livewire::test(ListLeaveEntitlements::class)
        ->assertActionDoesNotExist('initialize_year')
        ->callAction('create_manual', data: [
            'employment_id' => $employment->getKey(),
            'leave_type_id' => $annual->getKey(),
            'year' => (string) ($year + 1),
            'entitled_days' => '18',
        ])
        ->assertHasNoActionErrors();

    expect($nextYearEnt->fresh()?->entitled_days)->toBe(18.0);
});

it('shows standard entitled leave types and hides unearned zero-quota replacement leave until admin assigns or adjusts balance', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    /** @var User $staffUser */
    $staffUser = User::query()->where('email', 'staf.bst@ppn.test')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);

    /** @var Employee $employee */
    $employee = Employee::query()->where('user_id', $staffUser->getKey())->firstOrFail();
    /** @var Employment $employment */
    $employment = Employment::query()->where('employee_id', $employee->getKey())->where('is_archived', false)->firstOrFail();

    /** @var LeaveType $annual */
    $annual = LeaveType::query()->where('code', 'AL')->firstOrFail();
    /** @var LeaveType $medical */
    $medical = LeaveType::query()->where('code', 'MC')->firstOrFail();
    /** @var LeaveType $emergency */
    $emergency = LeaveType::query()->where('code', 'EL')->firstOrFail();
    /** @var LeaveType $replacement */
    $replacement = LeaveType::query()->where('code', 'RL')->firstOrFail();

    $year = (int) now()->year;
    /** @var LeaveEntitlement $alEntitlement */
    $alEntitlement = LeaveEntitlement::query()
        ->where('employment_id', $employment->getKey())
        ->where('leave_type_id', $annual->getKey())
        ->where('year', $year)
        ->firstOrFail();

    $expectedAlBalance = number_format($alEntitlement->available_days, 1);

    // 1. Staff opens /my-leaves and /my-leaves/create: sees standard entitled leaves (AL, MC, EL), NOT unearned 0-day RL
    $this->actingAs($staffUser);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($besut);
    app(BranchContext::class)->setBranch($besut);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    $this->get("/admin/{$besut->code}/my-leaves")
        ->assertOk()
        ->assertSee('Cuti Tahunan')
        ->assertSee($expectedAlBalance)
        ->assertDontSee('Cuti Sakit')
        ->assertDontSee('Cuti Kecemasan')
        ->assertDontSee('Cuti Gantian');

    $this->get("/admin/{$besut->code}/my-leaves/create")
        ->assertOk()
        ->assertSee('Cuti Tahunan')
        ->assertSee('Cuti Sakit')
        ->assertSee("Baki: {$expectedAlBalance} hari")
        ->assertDontSee('Cuti Gantian');

    $visibleTypes = MyLeaveResource::getVisibleEntitlements($employment, $year)->pluck('leave_type_id')->all();
    expect($visibleTypes)->toContain($annual->getKey(), $medical->getKey(), $emergency->getKey());
    expect($visibleTypes)->not->toContain($replacement->getKey());

    // Unassigned leave type (RL) cannot be submitted via CreateMyLeave
    Livewire::test(CreateMyLeave::class)
        ->fillForm([
            'leave_type_id' => $replacement->getKey(),
            'start_date' => "{$year}-06-06",
            'end_date' => "{$year}-06-06",
            'reason' => 'Cuba mohon RL tanpa kelayakan admin',
        ])
        ->call('create')
        ->assertHasFormErrors(['leave_type_id']);

    // 2. Admin adjusts Medical Leave (MC) and grants Replacement Leave (RL) (+2.0 days), and can toggle EL off
    $this->actingAs($besutAdmin);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    Livewire::test(ListLeaveEntitlements::class)
        ->callAction('create_manual', data: [
            'employment_id' => $employment->getKey(),
            'leave_type_id' => $medical->getKey(),
            'year' => (string) $year,
            'entitled_days' => '12',
        ])
        ->assertHasNoActionErrors();

    /** @var LeaveEntitlement $rlEntitlement */
    $rlEntitlement = LeaveEntitlement::query()
        ->where('employment_id', $employment->getKey())
        ->where('leave_type_id', $replacement->getKey())
        ->where('year', $year)
        ->firstOrFail();

    app(LeaveEntitlementService::class)->adjustBalance($rlEntitlement, 2.0, 'Cuti Gantian Program', $besutAdmin);

    LeaveEntitlement::query()
        ->where('employment_id', $employment->getKey())
        ->where('leave_type_id', $emergency->getKey())
        ->where('year', $year)
        ->update(['is_assigned' => false]);

    // 3. Staff now sees AL + updated MC (12.0) + granted RL (2.0), while disabled EL is hidden
    $this->actingAs($staffUser);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    $this->get("/admin/{$besut->code}/my-leaves")
        ->assertOk()
        ->assertSee('Cuti Tahunan')
        ->assertDontSee('Cuti Sakit')
        ->assertDontSee('Cuti Gantian')
        ->assertDontSee('Cuti Kecemasan');

    $this->get("/admin/{$besut->code}/my-leaves/create")
        ->assertOk()
        ->assertSee('Cuti Tahunan')
        ->assertSee('Baki: 12.0 hari')
        ->assertSee('Baki: 2.0 hari')
        ->assertDontSee('Cuti Kecemasan');

    $visibleAfterAssign = MyLeaveResource::getVisibleEntitlements($employment, $year)->pluck('leave_type_id')->all();
    expect($visibleAfterAssign)->toContain($annual->getKey(), $medical->getKey(), $replacement->getKey());
    expect($visibleAfterAssign)->not->toContain($emergency->getKey());

    // 4. ApplyTimeOff shows half-day leaves including RL (2.0) and excludes MC (disallows half-day) & disabled EL
    $this->get("/admin/{$besut->code}/apply-time-off")
        ->assertOk()
        ->assertSee('Cuti Tahunan')
        ->assertSee('Cuti Gantian')
        ->assertSee('Baki: 2.0 hari')
        ->assertDontSee('Cuti Kecemasan');
});

it('lets Super Admin, Admin PPN, and Admin PPK review balances, approve, reject, cancel, and filter leave applications safely without 500 errors', function (): void {
    /** @var Branch $ppn */
    $ppn = Branch::query()->where('code', 'PPN')->firstOrFail();
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $superAdmin */
    $superAdmin = User::query()->where('email', 'superadmin@ppn.test')->firstOrFail();
    /** @var User $hrPpn */
    $hrPpn = User::query()->where('email', 'hrppn@ppn.test')->firstOrFail();
    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    /** @var EmploymentType $permanent */
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    app(BranchContext::class)->setBranch($ppn);

    $deptIt = Department::query()->firstOrCreate(
        ['branch_id' => $ppn->getKey(), 'code' => 'LV-IT'],
        ['name_ms' => 'Bahagian IT Cuti', 'name_en' => 'IT Leave Dept', 'is_active' => true],
    );

    /** @var LeaveType $annual */
    $annual = LeaveType::query()->where('code', 'AL')->firstOrFail();

    $empOne = Employee::query()->create(['full_name' => 'Ahmad Cuti PPN', 'ic_no' => '910101-11-5011']);
    $employmentOne = Employment::query()->create([
        'branch_id' => $ppn->getKey(),
        'employee_id' => $empOne->getKey(),
        'department_id' => $deptIt->getKey(),
        'staff_no' => 'PPN-LA-01',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2024-01-01',
        'current_basic_salary_sen' => 300000,
        'status' => EmploymentStatus::Active,
    ]);

    $empTwo = Employee::query()->create(['full_name' => 'Farah Cuti PPN', 'ic_no' => '920202-11-5022']);
    $employmentTwo = Employment::query()->create([
        'branch_id' => $ppn->getKey(),
        'employee_id' => $empTwo->getKey(),
        'department_id' => $deptIt->getKey(),
        'staff_no' => 'PPN-LA-02',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2024-01-01',
        'current_basic_salary_sen' => 300000,
        'status' => EmploymentStatus::Active,
    ]);

    // Pick guaranteed Sunday/Monday working dates in 2027
    $sundayOne = CarbonImmutable::createFromDate(2027, 7, 1)->next(CarbonImmutable::SUNDAY);
    $sundayTwo = $sundayOne->addWeek();
    $sundayThree = $sundayTwo->addWeek();

    $service = app(LeaveApplicationService::class);
    $appPendingApprove = $service->submit(
        employment: $employmentOne,
        leaveTypeId: $annual->getKey(),
        startDate: $sundayOne,
        endDate: $sundayOne,
        reason: 'Cuti urusan keluarga PPN',
    );
    $appPendingReject = $service->submit(
        employment: $employmentTwo,
        leaveTypeId: $annual->getKey(),
        startDate: $sundayTwo,
        endDate: $sundayTwo,
        reason: 'Cuti kecemasan peribadi',
    );

    // 1. Super Admin loads /admin/PPN/leave-applications:
    // Sees balance summary, details modal with all balances, and approve/reject ONLY on Pending records
    $this->actingAs($superAdmin);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($ppn);
    app(BranchContext::class)->setBranch($ppn);
    app(PermissionRegistrar::class)->setPermissionsTeamId($ppn->getKey());

    $this->get("/admin/{$ppn->code}/leave-applications")
        ->assertOk()
        ->assertSee('Ahmad Cuti PPN')
        ->assertSee('15.0 / 16.0')
        ->assertSee('Bahagian IT Cuti');

    $detailsLivewire = Livewire::test(ListLeaveApplications::class)
        ->assertTableActionVisible('approve', $appPendingApprove)
        ->assertTableActionVisible('reject', $appPendingApprove)
        ->assertTableActionVisible('cancel', $appPendingApprove)
        ->mountTableAction('details', $appPendingApprove);

    $detailsHtml = $detailsLivewire->instance()->getMountedAction()?->getModalContent()?->render() ?? '';
    expect($detailsHtml)
        ->toContain('Ahmad Cuti PPN')
        ->toContain('Cuti urusan keluarga PPN')
        ->toContain('15.0');

    // Approve as Super Admin -> transitions to Approved, hides approve/reject even under Gate::before!
    Livewire::test(ListLeaveApplications::class)
        ->callTableAction('approve', $appPendingApprove, data: [
            'decision_notes' => 'Diluluskan oleh Super Admin',
        ])
        ->assertHasNoTableActionErrors()
        ->assertTableActionHidden('approve', $appPendingApprove->fresh())
        ->assertTableActionHidden('reject', $appPendingApprove->fresh())
        ->assertTableActionVisible('cancel', $appPendingApprove->fresh());

    $appPendingApprove->refresh();
    expect($appPendingApprove->status)->toBe(LeaveStatus::Approved);
    expect($appPendingApprove->decision_notes)->toBe('Diluluskan oleh Super Admin');

    // 2. Admin PPN filters by department/tabs, rejects $appPendingReject, and cancels $appPendingApprove restoring balance
    $this->actingAs($hrPpn);
    app(PermissionRegistrar::class)->setPermissionsTeamId($ppn->getKey());

    Livewire::test(ListLeaveApplications::class)
        ->set('activeTab', 'pending')
        ->assertCanSeeTableRecords([$appPendingReject])
        ->assertCanNotSeeTableRecords([$appPendingApprove])
        ->filterTable('department_id', (string) $deptIt->getKey())
        ->assertCanSeeTableRecords([$appPendingReject])
        ->callTableAction('reject', $appPendingReject, data: [
            'decision_notes' => 'Tarikh bertindih operasi',
        ])
        ->assertHasNoTableActionErrors();

    expect($appPendingReject->fresh()?->status)->toBe(LeaveStatus::Rejected);

    Livewire::test(ListLeaveApplications::class)
        ->set('activeTab', 'approved')
        ->assertCanSeeTableRecords([$appPendingApprove])
        ->callTableAction('cancel', $appPendingApprove, data: [
            'decision_notes' => 'Dibatalkan atas permintaan staf',
        ])
        ->assertHasNoTableActionErrors();

    expect($appPendingApprove->fresh()?->status)->toBe(LeaveStatus::Cancelled);

    /** @var LeaveEntitlement $entOne */
    $entOne = LeaveEntitlement::query()
        ->where('employment_id', $employmentOne->getKey())
        ->where('leave_type_id', $annual->getKey())
        ->where('year', 2027)
        ->firstOrFail();

    expect($entOne->used_days)->toBe(0.0);
    expect($entOne->available_days)->toBe(16.0);

    // 3. CreateLeaveApplication form shows balance preview & creates record cleanly for Admin PPN
    Livewire::test(CreateLeaveApplication::class)
        ->fillForm([
            'employment_id' => $employmentOne->getKey(),
            'leave_type_id' => $annual->getKey(),
            'start_date' => $sundayThree->toDateString(),
            'end_date' => $sundayThree->toDateString(),
            'is_half_day' => false,
            'reason' => 'Cuti melalui borang admin',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $createdLeave = LeaveApplication::query()
        ->where('employment_id', $employmentOne->getKey())
        ->whereDate('start_date', $sundayThree->toDateString())
        ->first();

    expect($createdLeave)->not->toBeNull();
    expect($createdLeave?->status)->toBe(LeaveStatus::Pending);

    // Bulk approve selected works cleanly on pending records
    Livewire::test(ListLeaveApplications::class)
        ->callTableBulkAction('approve_selected', [$createdLeave])
        ->assertHasNoTableBulkActionErrors();

    expect($createdLeave->fresh()?->status)->toBe(LeaveStatus::Approved);

    // 3b. Clicking staff name opens multi-year leave history modal (e.g. 2027 and 2028)
    $sunday2028 = CarbonImmutable::createFromDate(2028, 3, 5)->next(CarbonImmutable::SUNDAY);
    $leave2028 = $service->submit(
        employment: $employmentOne,
        leaveTypeId: $annual->getKey(),
        startDate: $sunday2028,
        endDate: $sunday2028,
        reason: 'Cuti tahun hadapan 2028',
    );

    $historyLivewire = Livewire::test(ListLeaveApplications::class)
        ->call('mountAction', 'staff_leave_history', [], ['table' => true, 'recordKey' => (string) $leave2028->getKey()]);

    $staffHistoryHtml = $historyLivewire->instance()->getMountedAction()?->getModalContent()?->render() ?? '';
    expect($staffHistoryHtml)
        ->toContain('Ahmad Cuti PPN')
        ->toContain('2027')
        ->toContain('2028')
        ->toContain('Cuti melalui borang admin')
        ->toContain('Cuti tahun hadapan 2028');

    // 4. Admin PPK (Besut) can also approve PPK Besut leave applications without error
    app(BranchContext::class)->setBranch($besut);
    Filament::setTenant($besut);

    $besutEmp = Employee::query()->create(['full_name' => 'Staf Cuti Besut', 'ic_no' => '930303-11-5033']);
    $besutEmployment = Employment::query()->create([
        'branch_id' => $besut->getKey(),
        'employee_id' => $besutEmp->getKey(),
        'staff_no' => 'BST-LA-01',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2024-01-01',
        'current_basic_salary_sen' => 300000,
        'status' => EmploymentStatus::Active,
    ]);
    /** @var LeaveType $besutAl */
    $besutAl = LeaveType::query()
        ->withoutGlobalScope('branch')
        ->where('branch_id', $besut->getKey())
        ->where('code', 'AL')
        ->firstOrFail();

    $besutLeave = $service->submit(
        employment: $besutEmployment,
        leaveTypeId: $besutAl->getKey(),
        startDate: CarbonImmutable::createFromDate(2027, 8, 1)->next(CarbonImmutable::SUNDAY),
        endDate: CarbonImmutable::createFromDate(2027, 8, 1)->next(CarbonImmutable::SUNDAY),
        reason: 'Cuti PPK Besut',
    );

    $this->actingAs($besutAdmin);
    Filament::setTenant($besut);
    app(BranchContext::class)->setBranch($besut);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    Livewire::test(ListLeaveApplications::class)
        ->callTableAction('approve', $besutLeave, data: ['decision_notes' => 'Diluluskan Admin PPK'])
        ->assertHasNoTableActionErrors();

    expect($besutLeave->fresh()?->status)->toBe(LeaveStatus::Approved);
});
