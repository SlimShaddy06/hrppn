<?php

declare(strict_types=1);

use App\Enums\EmploymentStatus;
use App\Enums\LeaveStatus;
use App\Enums\OvertimeDayType;
use App\Enums\OvertimeStatus;
use App\Enums\PayrollStatus;
use App\Enums\Tp1Status;
use App\Filament\Pages\MyProfile;
use App\Filament\Pages\MyTp1;
use App\Filament\Pages\SupervisorApprovals;
use App\Filament\Resources\MyOvertimes\Pages\CreateMyOvertime;
use App\Filament\Resources\MyOvertimes\Pages\ListMyOvertimes;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Employment;
use App\Models\EmploymentType;
use App\Models\LeaveType;
use App\Models\OvertimeRequest;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\ProfileUpdateRequest;
use App\Models\Tp1Declaration;
use App\Models\User;
use App\Services\Employee\ProfileUpdateRequestService;
use App\Services\Leave\LeaveApplicationService;
use App\Services\Payroll\PayrollRunnerService;
use App\Support\BranchContext;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed();
});

it('allows staff to submit family/dependent updates (emergency contact & child) for HR approval', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    /** @var User $staffUser */
    $staffUser = User::query()->where('email', 'staf.bst@ppn.test')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);
    /** @var Employee $employee */
    $employee = Employee::query()->where('user_id', $staffUser->getKey())->firstOrFail();

    $this->actingAs($staffUser);

    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($besut);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    Livewire::test(MyProfile::class)
        ->fillForm([
            'ec_name' => 'Aminah binti Ali',
            'ec_relationship' => 'Ibu',
            'ec_phone' => '013-8889999',
            'ec_is_primary' => true,
            'child_name' => 'Aiman bin Zaki',
            'child_ic' => '180202-11-5001',
            'child_dob' => '2018-02-02',
            'child_tertiary' => false,
            'child_disabled' => false,
        ])
        ->call('submitRequest')
        ->assertHasNoFormErrors();

    /** @var ProfileUpdateRequest $req */
    $req = ProfileUpdateRequest::query()->where('user_id', $staffUser->getKey())->latest('id')->firstOrFail();
    app(ProfileUpdateRequestService::class)->approve($req, $besutAdmin, 'Sah');

    $employee->refresh();
    expect($employee->emergencyContacts()->where('name', 'Aminah binti Ali')->exists())->toBeTrue();
    expect($employee->children()->where('name', 'Aiman bin Zaki')->exists())->toBeTrue();
});

it('allows staff to submit Borang TP1 and reduces monthly PCB after HR approval', function (): void {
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
    $employment = Employment::query()->where('employee_id', $employee->getKey())->firstOrFail();
    $employment->update(['current_basic_salary_sen' => 650000]); // RM 6,500 so PCB is significant

    // Compute baseline run in July 2027 without TP1
    $runner = app(PayrollRunnerService::class);
    $runBefore = PayrollRun::query()->create(['year' => 2027, 'month' => 7, 'status' => PayrollStatus::Draft]);
    $runBefore = $runner->compute($runBefore, $besutAdmin->getKey());
    /** @var PayrollItem $itemBefore */
    $itemBefore = $runBefore->items()->where('employment_id', $employment->getKey())->firstOrFail();
    expect($itemBefore->pcb_sen)->toBeGreaterThan(0);

    // Staff submits TP1 for 2027
    $this->actingAs($staffUser)->get("/admin/{$besut->code}/my-tp1")->assertOk();

    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($besut);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    Livewire::test(MyTp1::class)
        ->fillForm([
            'year' => 2027,
            'medical_parents_rm' => '8000.00',
            'lifestyle_rm' => '2500.00',
            'sspn_rm' => '5000.00',
        ])
        ->call('submit')
        ->assertHasNoFormErrors();

    /** @var Tp1Declaration $decl */
    $decl = Tp1Declaration::query()->where('employment_id', $employment->getKey())->where('year', 2027)->firstOrFail();
    expect($decl->total_relief_sen)->toBe(1550000); // RM 15,500
    expect($decl->status)->toBe(Tp1Status::Pending);

    // Staff cannot access HR TP1 approval resource
    $this->actingAs($staffUser)->get("/admin/{$besut->code}/tp1-declarations")->assertForbidden();
    $this->actingAs($besutAdmin)->get("/admin/{$besut->code}/tp1-declarations")->assertOk();

    // HR approves TP1
    $decl->update([
        'status' => Tp1Status::Approved,
        'reviewed_by' => $besutAdmin->getKey(),
        'reviewed_at' => now(),
    ]);

    // Compute August 2027 with approved TP1 -> PCB must decrease
    $runAfter = PayrollRun::query()->create(['year' => 2027, 'month' => 8, 'status' => PayrollStatus::Draft]);
    $runAfter = $runner->compute($runAfter, $besutAdmin->getKey());
    /** @var PayrollItem $itemAfter */
    $itemAfter = $runAfter->items()->where('employment_id', $employment->getKey())->firstOrFail();

    expect($itemAfter->pcb_sen)->toBeLessThan($itemBefore->pcb_sen);
});

it('supports staff self-service overtime requests and supervisor/acting approval inbox', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $staffUser */
    $staffUser = User::query()->where('email', 'staf.bst@ppn.test')->firstOrFail();
    /** @var EmploymentType $permanent */
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);

    /** @var Employment $staffEmployment */
    $staffEmployment = Employment::query()->whereHas('employee', fn ($q) => $q->where('user_id', $staffUser->getKey()))->firstOrFail();

    // Create a subordinate staff user supervised by $staffEmployment, plus an acting supervisor
    $subUser = User::query()->create([
        'name' => 'Subordinate Staff',
        'email' => 'sub.bst@ppn.test',
        'password' => 'Hrppn@2026!',
        'locale' => 'ms',
        'is_active' => true,
    ]);
    $subUser->branches()->attach($besut->getKey());
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());
    $subUser->assignRole('staff');

    $subEmployee = Employee::query()->create([
        'user_id' => $subUser->getKey(),
        'full_name' => 'Subordinate Besut',
        'ic_no' => '970101-11-5777',
    ]);

    $actingUser = User::query()->create([
        'name' => 'Acting Supervisor',
        'email' => 'acting.bst@ppn.test',
        'password' => 'Hrppn@2026!',
        'locale' => 'ms',
        'is_active' => true,
    ]);
    $actingUser->branches()->attach($besut->getKey());
    $actingUser->assignRole('staff');

    $actingEmployee = Employee::query()->create([
        'user_id' => $actingUser->getKey(),
        'full_name' => 'Acting Supervisor Besut',
        'ic_no' => '880101-11-5888',
    ]);
    $actingEmployment = Employment::query()->create([
        'employee_id' => $actingEmployee->getKey(),
        'staff_no' => 'PPKBESUT-ACT-01',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2022-01-01',
        'current_basic_salary_sen' => 350000,
        'status' => EmploymentStatus::Active,
    ]);

    $subEmployment = Employment::query()->create([
        'employee_id' => $subEmployee->getKey(),
        'staff_no' => 'PPKBESUT-SUB-01',
        'employment_type_id' => $permanent->getKey(),
        'supervisor_employment_id' => $staffEmployment->getKey(),
        'acting_supervisor_employment_id' => $actingEmployment->getKey(),
        'joined_at' => '2025-01-01',
        'current_basic_salary_sen' => 240000,
        'status' => EmploymentStatus::Active,
    ]);

    // Subordinate submits Leave & OT
    /** @var LeaveType $annual */
    $annual = LeaveType::query()->where('code', 'AL')->firstOrFail();
    $leaveApp = app(LeaveApplicationService::class)->submit(
        employment: $subEmployment,
        leaveTypeId: $annual->getKey(),
        startDate: CarbonImmutable::parse('2027-09-05'),
        endDate: CarbonImmutable::parse('2027-09-05'),
        reason: 'Urusan keluarga',
    );

    $otReq = OvertimeRequest::query()->create([
        'employment_id' => $subEmployment->getKey(),
        'employee_id' => $subEmployee->getKey(),
        'work_date' => '2027-09-06',
        'day_type' => OvertimeDayType::Normal,
        'hours' => 3.0,
        'hourly_rate_sen' => 1154,
        'multiplier_bps' => 150,
        'calculated_amount_sen' => 5192,
        'reason' => 'Kerja stok',
        'status' => OvertimeStatus::Pending,
    ]);

    // Subordinate sees own OT in MyOvertimes, and CANNOT access SupervisorApprovals (403)
    $this->actingAs($subUser)->get("/admin/{$besut->code}/my-overtimes")->assertOk();
    $this->actingAs($subUser)->get("/admin/{$besut->code}/supervisor-approvals")->assertForbidden();

    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($besut);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    Livewire::test(ListMyOvertimes::class)->assertCanSeeTableRecords([$otReq]);

    // Direct supervisor accesses SupervisorApprovals and approves subordinate's leave
    session()->flush();
    $this->actingAs($staffUser)->get("/admin/{$besut->code}/supervisor-approvals")->assertOk();
    Filament::setTenant($besut);
    Livewire::test(SupervisorApprovals::class)
        ->call('approveLeave', $leaveApp->getKey());
    expect($leaveApp->fresh()->status)->toBe(LeaveStatus::Approved);

    // Acting supervisor also accesses SupervisorApprovals and approves subordinate's OT
    session()->flush();
    $this->actingAs($actingUser)->get("/admin/{$besut->code}/supervisor-approvals")->assertOk();
    Filament::setTenant($besut);
    Livewire::test(SupervisorApprovals::class)
        ->call('approveOvertime', $otReq->getKey());
    expect($otReq->fresh()->status)->toBe(OvertimeStatus::Approved);
});

it('allows staff to upload a supporting attachment when applying for overtime in MyOvertimes', function (): void {
    Storage::fake('private');

    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $staffUser */
    $staffUser = User::query()->where('email', 'staf.bst@ppn.test')->firstOrFail();
    $staffUser->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    $staffEmployment = Employment::query()
        ->withoutGlobalScope('branch')
        ->where('branch_id', $besut->getKey())
        ->whereHas('employee', fn ($q) => $q->where('user_id', $staffUser->getKey()))
        ->firstOrFail();

    /** @var EmploymentType $permanent */
    $permanent = EmploymentType::query()->firstOrFail();

    $supervisorUser = User::query()->create([
        'name' => 'OT Supervisor',
        'email' => 'ot.supervisor@ppn.test',
        'password' => 'Hrppn@2026!',
        'locale' => 'ms',
        'is_active' => true,
        'app_authentication_secret' => 'JBSWY3DPEHPK3PXP',
    ]);
    $supervisorUser->branches()->attach($besut->getKey());
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());
    $supervisorUser->assignRole('staff');

    $supervisorEmployee = Employee::query()->create([
        'branch_id' => $besut->getKey(),
        'user_id' => $supervisorUser->getKey(),
        'full_name' => 'OT Supervisor Besut',
        'ic_no' => '860101-11-5666',
    ]);
    $supervisorEmployment = Employment::query()->create([
        'branch_id' => $besut->getKey(),
        'employee_id' => $supervisorEmployee->getKey(),
        'staff_no' => 'PPKBESUT-SUP-OT',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2021-01-01',
        'current_basic_salary_sen' => 400000,
        'status' => EmploymentStatus::Active,
    ]);

    $staffEmployment->update(['supervisor_employment_id' => $supervisorEmployment->getKey()]);

    /** @var User $outsiderUser */
    $outsiderUser = User::query()->where('email', 'admin.ktg@ppn.test')->firstOrFail();
    $outsiderUser->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    $this->actingAs($staffUser);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($besut);
    app(BranchContext::class)->setBranch($besut);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    $memoImage = UploadedFile::fake()->image('arahan-ot.png', 1800, 1200);

    Livewire::test(CreateMyOvertime::class)
        ->fillForm([
            'work_date' => '2027-09-12',
            'day_type' => OvertimeDayType::Normal->value,
            'hours' => 3.5,
            'reason' => 'Tugasan penyelenggaraan luar waktu pejabat',
            'attachment_path' => $memoImage,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    /** @var OvertimeRequest $created */
    $created = OvertimeRequest::query()
        ->where('employment_id', $staffEmployment->getKey())
        ->whereDate('work_date', '2027-09-12')
        ->firstOrFail();

    expect($created->attachment_path)->toStartWith('overtime-attachments/')->toEndWith('.jpg');
    expect($created->attachment_disk)->toBe('private');
    Storage::disk('private')->assertExists((string) $created->attachment_path);

    $signedInlineUrl = $created->attachmentSignedUrl(true);
    expect($signedInlineUrl)->not->toBeNull();

    $this->actingAs($staffUser)
        ->get((string) $signedInlineUrl)
        ->assertOk();

    $this->actingAs($supervisorUser)
        ->get((string) $signedInlineUrl)
        ->assertOk();

    $this->actingAs($outsiderUser)
        ->get((string) $signedInlineUrl)
        ->assertForbidden();
});
