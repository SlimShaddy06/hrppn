<?php

declare(strict_types=1);

use App\Enums\AttendanceStatus;
use App\Enums\ClaimStatus;
use App\Enums\EmploymentStatus;
use App\Enums\LeaveStatus;
use App\Enums\PayrollStatus;
use App\Enums\SystemRole;
use App\Filament\Resources\AttendanceLogs\Pages\ListAttendanceLogs;
use App\Filament\Resources\Claims\Pages\ListClaims;
use App\Filament\Resources\MyClaims\Pages\CreateMyClaim;
use App\Models\AttendanceLog;
use App\Models\Branch;
use App\Models\Claim;
use App\Models\ClaimType;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\Employment;
use App\Models\EmploymentType;
use App\Models\LeaveApplication;
use App\Models\LeaveType;
use App\Models\LetterTemplate;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\Attendance\AttendanceService;
use App\Services\Claim\ClaimService;
use App\Services\Letter\LetterGeneratorService;
use App\Services\Payroll\PayrollRunnerService;
use App\Support\BranchContext;
use App\Support\ClaimReceiptOptimizer;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed();
});

it('calculates tiered mileage claims, enforces annual limits, and pays approved claims via payroll', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    /** @var User $staffUser */
    $staffUser = User::query()->where('email', 'staf.bst@ppn.test')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);

    /** @var Employment $employment */
    $employment = Employment::query()->whereHas('employee', fn ($q) => $q->where('user_id', $staffUser->getKey()))->firstOrFail();
    /** @var ClaimType $mileage */
    $mileage = ClaimType::query()->where('code', 'MILEAGE')->firstOrFail();
    /** @var ClaimType $medical */
    $medical = ClaimType::query()->where('code', 'MEDICAL')->firstOrFail();

    $claimService = app(ClaimService::class);

    // 600 km = (500 * 85) + (100 * 65) = 42,500 + 6,500 = 49,000 sen (RM 490.00)
    expect($claimService->calculateMileageSen($mileage, 600.0))->toBe(49000);

    // Medical claim requires receipt
    expect(fn () => $claimService->submit(
        employment: $employment,
        title: 'Klinik',
        month: 10,
        year: 2027,
        items: [[
            'claim_type_id' => $medical->getKey(),
            'expense_date' => '2027-10-05',
            'description' => 'Rawatan',
            'amount_sen' => 10000,
        ]],
    ))->toThrow(LogicException::class);

    // Medical claim exceeding annual limit RM 1,500 throws
    expect(fn () => $claimService->submit(
        employment: $employment,
        title: 'Klinik Besar',
        month: 10,
        year: 2027,
        items: [[
            'claim_type_id' => $medical->getKey(),
            'expense_date' => '2027-10-05',
            'description' => 'Pembedahan',
            'amount_sen' => 200000,
            'receipt_path' => 'claim-receipts/demo.pdf',
        ]],
    ))->toThrow(LogicException::class);

    // Submit valid mileage claim and approve
    $claim = $claimService->submit(
        employment: $employment,
        title: 'Lawatan Ladang Oktober',
        month: 10,
        year: 2027,
        items: [[
            'claim_type_id' => $mileage->getKey(),
            'expense_date' => '2027-10-10',
            'description' => 'Besut ke Kemaman pergi balik',
            'distance_km' => 600.0,
        ]],
        payWithPayroll: true,
    );

    expect($claim->total_amount_sen)->toBe(49000);
    $claimService->approve($claim, $besutAdmin, 'Sah');

    // Run October 2027 payroll -> claim included as CLAIM line, then marked Paid on lock
    $runner = app(PayrollRunnerService::class);
    $run = PayrollRun::query()->create(['year' => 2027, 'month' => 10, 'status' => PayrollStatus::Draft]);
    $run = $runner->compute($run, $besutAdmin->getKey());

    /** @var PayrollItem $item */
    $item = $run->items()->with('lines')->where('employment_id', $employment->getKey())->firstOrFail();
    $claimLine = $item->lines->firstWhere('code', 'CLAIM');
    expect($claimLine)->not->toBeNull();
    expect($claimLine->amount_sen)->toBe(49000);

    $run = $runner->approve($run, $besutAdmin);
    $runner->lock($run);

    $claim->refresh();
    expect($claim->status)->toBe(ClaimStatus::Paid);
    expect($claim->payroll_run_id)->toBe($run->getKey());

    // Staff & Admin claim routes
    $this->actingAs($staffUser)->get("/admin/{$besut->code}/my-claims")->assertOk();
    $this->actingAs($staffUser)->get("/admin/{$besut->code}/claims")->assertForbidden();
    session()->flush();
    $this->actingAs($besutAdmin)->get("/admin/{$besut->code}/claims")
        ->assertOk()
        ->assertSee(Claim::formatPeriodLabel(2027, 10));

    // Create another claim in December 2026 and verify monthly grouping & filters
    $decClaim = Claim::query()->create([
        'branch_id' => $besut->getKey(),
        'employment_id' => $employment->getKey(),
        'employee_id' => $employment->employee_id,
        'claim_no' => 'CLM-BST-DEC-2026',
        'title' => 'Tuntutan Disember',
        'claim_month' => 12,
        'claim_year' => 2026,
        'total_amount_sen' => 5000,
        'pay_with_payroll' => true,
        'status' => ClaimStatus::Pending->value,
        'submitted_at' => now(),
    ]);

    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($besut);
    app(BranchContext::class)->setBranch($besut);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    Livewire::test(ListClaims::class)
        ->assertCanSeeTableRecords([$claim, $decClaim])
        ->filterTable('claim_month', 12)
        ->filterTable('claim_year', 2026)
        ->assertCanSeeTableRecords([$decClaim])
        ->assertCanNotSeeTableRecords([$claim]);
});

it('enforces geofence on attendance clock-in, tracks late/early leave, and imports biometric CSV', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    $besut->update([
        'latitude' => 5.8330000,
        'longitude' => 102.5500000,
        'geofence_radius_meters' => 200,
    ]);

    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    /** @var User $staffUser */
    $staffUser = User::query()->where('email', 'staf.bst@ppn.test')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);
    /** @var Employment $employment */
    $employment = Employment::query()->whereHas('employee', fn ($q) => $q->where('user_id', $staffUser->getKey()))->firstOrFail();

    $attendance = app(AttendanceService::class);

    // Outside geofence (~5 km away) fails
    expect(fn () => $attendance->clockIn(
        employment: $employment,
        timestamp: CarbonImmutable::parse('2027-10-11 08:15:00', 'Asia/Kuala_Lumpur'),
        lat: 5.8800000,
        lng: 102.5500000,
    ))->toThrow(LogicException::class);

    // Inside geofence at 08:20 (20 mins late) succeeds
    $log = $attendance->clockIn(
        employment: $employment,
        timestamp: CarbonImmutable::parse('2027-10-11 08:20:00', 'Asia/Kuala_Lumpur'),
        lat: 5.8335000,
        lng: 102.5502000,
    );
    expect($log->is_within_geofence)->toBeTrue();
    expect($log->late_minutes)->toBe(20);
    expect($log->status)->toBe(AttendanceStatus::Late);

    // Clock out at 16:45 (15 mins early)
    $updated = $attendance->clockOut(
        employment: $employment,
        timestamp: CarbonImmutable::parse('2027-10-11 16:45:00', 'Asia/Kuala_Lumpur'),
        lat: 5.8335000,
        lng: 102.5502000,
    );
    expect($updated->early_leave_minutes)->toBe(15);

    // Biometric CSV import
    $csv = "staff_no,work_date,clock_in,clock_out\n{$employment->staff_no},2027-10-12,07:55,17:05\n";
    $result = $attendance->importBiometricCsv($besut, $csv);
    expect($result['imported'])->toBe(1);
    expect($result['errors'])->toBeEmpty();

    $this->actingAs($staffUser)->get("/admin/{$besut->code}/my-attendance")->assertOk();
    session()->flush();
    $this->actingAs($besutAdmin)->get("/admin/{$besut->code}/attendance-logs")->assertOk();
});

it('generates bilingual PDF letters from templates, attaches to personnel file, and isolates across branches', function (): void {
    Storage::fake('private');

    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    /** @var User $kemamanAdmin */
    $kemamanAdmin = User::query()->where('email', 'admin.kmn@ppn.test')->firstOrFail();
    /** @var EmploymentType $permanent */
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);

    $employee = Employee::query()->create(['full_name' => 'Aminah Surat', 'ic_no' => '930101-11-5333']);
    $employment = Employment::query()->create([
        'employee_id' => $employee->getKey(),
        'staff_no' => 'PPKBESUT-LTR-01',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2026-01-01',
        'current_basic_salary_sen' => 310000,
        'status' => EmploymentStatus::Active,
    ]);

    /** @var LetterTemplate $template */
    $template = LetterTemplate::query()->where('code', 'CONFIRMATION')->firstOrFail();

    $letter = app(LetterGeneratorService::class)->generate(
        employment: $employment,
        template: $template,
        locale: 'ms',
        issuedDate: CarbonImmutable::parse('2027-10-15'),
        attachToPersonnelFile: true,
    );

    expect($letter->reference_no)->toStartWith('PPKBESUT/HR/2027/');
    expect($letter->body_rendered)->toContain('Aminah Surat')->toContain('RM 3,100.00');
    Storage::disk('private')->assertExists((string) $letter->pdf_path);
    expect(EmployeeDocument::query()->where('employee_id', $employee->getKey())->exists())->toBeTrue();

    $signedUrl = URL::temporarySignedRoute('letters.download', now()->addMinutes(10), ['letter' => $letter->getKey()]);
    $this->actingAs($besutAdmin)->get($signedUrl)->assertOk();

    session()->flush();
    $this->actingAs($kemamanAdmin)->get($signedUrl)->assertForbidden();
});

it('optimizes claim receipt uploads, displays receipt controls in claim tables, and authorizes inline viewing and downloading', function (): void {
    Storage::fake('private');

    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    /** @var User $kemamanAdmin */
    $kemamanAdmin = User::query()->where('email', 'admin.kmn@ppn.test')->firstOrFail();
    /** @var User $staffUser */
    $staffUser = User::query()->where('email', 'staf.bst@ppn.test')->firstOrFail();
    /** @var EmploymentType $permanent */
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);

    /** @var Employment $staffEmployment */
    $staffEmployment = Employment::query()->whereHas('employee', fn ($q) => $q->where('user_id', $staffUser->getKey()))->firstOrFail();
    /** @var ClaimType $mealType */
    $mealType = ClaimType::query()->where('code', 'MEAL')->firstOrFail();

    // Assign a non-admin supervisor user in Besut to verify receipt access on supervisor approvals
    $supervisorUser = User::query()->create([
        'name' => 'Penyelia Besut',
        'email' => 'penyelia.bst@ppn.test',
        'password' => 'password',
        'is_active' => true,
    ]);
    $supervisorUser->branches()->attach($besut->getKey());
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());
    $supervisorUser->assignRole(SystemRole::Staff->value);
    $supervisorEmployee = Employee::query()->create([
        'user_id' => $supervisorUser->getKey(),
        'full_name' => 'Penyelia Besut',
        'ic_no' => '880101-11-5555',
    ]);
    $supervisorEmployment = Employment::query()->create([
        'employee_id' => $supervisorEmployee->getKey(),
        'staff_no' => 'PPKBESUT-SUP-01',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2025-01-01',
        'current_basic_salary_sen' => 450000,
        'status' => EmploymentStatus::Active,
    ]);
    $staffEmployment->update(['supervisor_employment_id' => $supervisorEmployment->getKey()]);

    // 1. Large image upload via CreateMyClaim form should be required when Meal requires receipt & resized to <= 1600px JPEG on private disk
    $this->actingAs($staffUser);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($besut);
    app(BranchContext::class)->setBranch($besut);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    $imageUpload = UploadedFile::fake()->image('resit-telefon.png', 2400, 1800);

    Livewire::test(CreateMyClaim::class)
        ->fillForm([
            'title' => 'Makan Mesyuarat Dengan Resit',
            'claim_month' => 11,
            'claim_year' => 2027,
            'pay_with_payroll' => true,
            'items' => [
                [
                    'claim_type_id' => $mealType->getKey(),
                    'expense_date' => '2027-11-02',
                    'description' => 'Resit kedai makan',
                    'amount_rm' => '45.00',
                    'receipt_path' => [$imageUpload],
                ],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    /** @var Claim $claim */
    $claim = Claim::query()->where('title', 'Makan Mesyuarat Dengan Resit')->firstOrFail();
    $claimItem = $claim->items()->firstOrFail();
    $storedImagePath = (string) $claimItem->receipt_path;

    expect($storedImagePath)->toStartWith('claim-receipts/')->toEndWith('.jpg');
    Storage::disk('private')->assertExists($storedImagePath);

    $optimizedInfo = getimagesizefromstring((string) Storage::disk('private')->get($storedImagePath));
    expect($optimizedInfo)->not->toBeFalse();
    expect($optimizedInfo[0])->toBe(1600);
    expect($optimizedInfo[1])->toBe(1200);

    // Missing receipt when ClaimType requires_receipt fails form validation
    Livewire::test(CreateMyClaim::class)
        ->fillForm([
            'title' => 'Makan Tanpa Resit',
            'claim_month' => 11,
            'claim_year' => 2027,
            'items' => [
                [
                    'claim_type_id' => $mealType->getKey(),
                    'expense_date' => '2027-11-03',
                    'description' => 'Tiada resit',
                    'amount_rm' => '20.00',
                ],
            ],
        ])
        ->call('create')
        ->assertHasFormErrors(['items.0.receipt_path']);

    expect(Claim::query()->where('title', 'Makan Tanpa Resit')->exists())->toBeFalse();

    // PDF upload should be kept untouched on private disk
    $pdfUpload = UploadedFile::fake()->createWithContent('resit-rasmi.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\n%%EOF");
    $storedPdfPath = ClaimReceiptOptimizer::storeUploadedFile($pdfUpload);
    expect($storedPdfPath)->not->toBeNull()->toStartWith('claim-receipts/');
    Storage::disk('private')->assertExists((string) $storedPdfPath);

    $downloadUrl = URL::temporarySignedRoute('claims.receipt', now()->addMinutes(10), ['claimItem' => $claimItem->getKey()]);
    $inlineUrl = URL::temporarySignedRoute('claims.receipt', now()->addMinutes(10), ['claimItem' => $claimItem->getKey(), 'inline' => 1]);

    // Staff owner can view/download + see receipt count in My Claims
    $this->actingAs($staffUser)->get($downloadUrl)->assertOk();
    $this->actingAs($staffUser)->get($inlineUrl)->assertOk();
    $this->actingAs($staffUser)->get("/admin/{$besut->code}/my-claims")->assertOk()->assertSee('1 / 1');

    // Same-branch admin can inspect claim receipt and see receipt count in Claims Management
    session()->flush();
    $this->actingAs($besutAdmin)->get($downloadUrl)->assertOk();
    $this->actingAs($besutAdmin)->get($inlineUrl)->assertOk();
    $this->actingAs($besutAdmin)->get("/admin/{$besut->code}/claims")->assertOk()->assertSee('1 / 1');

    // Assigned supervisor can view receipt & see receipt button on supervisor approvals page
    session()->flush();
    $this->actingAs($supervisorUser)->get($inlineUrl)->assertOk();
    $this->actingAs($supervisorUser)->get("/admin/{$besut->code}/supervisor-approvals")->assertOk()->assertSee($claim->claim_no);

    // Other branch admin cannot access receipt
    session()->flush();
    $this->actingAs($kemamanAdmin)->get($downloadUrl)->assertForbidden();
});

it('resolves and displays check-in and check-out location names on attendance logs and my-attendance', function (): void {
    config()->set('hrppn.attendance.reverse_geocode_enabled', true);

    Http::fake([
        'nominatim.openstreetmap.org/reverse*' => Http::sequence()
            ->push([
                'name' => 'Wisma Peladang',
                'address' => [
                    'road' => 'Jalan Sultan Mohamad',
                    'suburb' => 'Gong Kapas',
                    'city' => 'Kuala Terengganu',
                    'state' => 'Terengganu',
                ],
            ], 200)
            ->push([], 429)
            ->push([
                'name' => 'Pejabat PPK Besut',
                'address' => [
                    'road' => 'Jalan Besar Jerteh',
                    'town' => 'Jerteh',
                    'state' => 'Terengganu',
                ],
            ], 200),
        'api.bigdatacloud.net/data/reverse-geocode-client*' => Http::response([
            'locality' => 'Batu Buruk',
            'city' => 'Kuala Terengganu',
            'principalSubdivision' => 'Terengganu',
        ], 200),
    ]);

    /** @var Branch $ppn */
    $ppn = Branch::query()->where('code', 'PPN')->firstOrFail();
    /** @var User $hrPpn */
    $hrPpn = User::query()->where('email', 'hrppn@ppn.test')->firstOrFail();
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $staffUser */
    $staffUser = User::query()->where('email', 'staf.bst@ppn.test')->firstOrFail();

    app(BranchContext::class)->setBranch($ppn);
    /** @var EmploymentType $permanent */
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    $employee = Employee::query()->create(['full_name' => 'Zaki Lokasi', 'ic_no' => '910101-11-5123']);
    $employment = Employment::query()->create([
        'branch_id' => $ppn->getKey(),
        'employee_id' => $employee->getKey(),
        'staff_no' => 'PPN-LOC-01',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2024-01-01',
        'current_basic_salary_sen' => 300000,
        'status' => EmploymentStatus::Active,
    ]);

    $attendance = app(AttendanceService::class);
    $log = $attendance->clockIn(
        employment: $employment,
        timestamp: CarbonImmutable::parse('2027-11-10 08:05:00', 'Asia/Kuala_Lumpur'),
        lat: 5.3198123,
        lng: 103.1324567,
        enforceGeofence: false,
    );
    expect($log->clock_in_location)->toBe('Wisma Peladang, Jalan Sultan Mohamad, Gong Kapas, Kuala Terengganu');

    // Even if client sends raw GPS coordinates and Nominatim returns 429, BigDataCloud fallback resolves place name
    $log = $attendance->clockOut(
        employment: $employment,
        timestamp: CarbonImmutable::parse('2027-11-10 17:10:00', 'Asia/Kuala_Lumpur'),
        lat: 5.3111000,
        lng: 103.1555000,
        locationName: '5.31110, 103.15550',
    );
    expect($log->clock_out_location)->toBe('Batu Buruk, Kuala Terengganu, Terengganu');

    // Legacy log without stored clock_out_location resolves place name and persists it without showing raw coordinates
    app(BranchContext::class)->setBranch($besut);
    /** @var Employment $staffEmployment */
    $staffEmployment = Employment::query()->whereHas('employee', fn ($q) => $q->where('user_id', $staffUser->getKey()))->firstOrFail();

    $legacyLog = AttendanceLog::query()->withoutGlobalScope('branch')->create([
        'branch_id' => $besut->getKey(),
        'employment_id' => $staffEmployment->getKey(),
        'employee_id' => $staffEmployment->employee_id,
        'work_date' => '2027-11-11',
        'clock_in_at' => CarbonImmutable::parse('2027-11-11 08:00:00', 'Asia/Kuala_Lumpur'),
        'clock_out_at' => CarbonImmutable::parse('2027-11-11 17:05:00', 'Asia/Kuala_Lumpur'),
        'clock_in_lat' => 5.7351000,
        'clock_in_lng' => 102.4951000,
        'clock_out_lat' => 5.7351000,
        'clock_out_lng' => 102.4951000,
        'is_within_geofence' => true,
        'source' => 'web',
        'status' => AttendanceStatus::Present,
        'late_minutes' => 0,
        'early_leave_minutes' => 0,
    ]);

    $this->actingAs($staffUser)->get("/admin/{$besut->code}/my-attendance?month=11&year=2027")
        ->assertOk()
        ->assertSee('Pejabat PPK Besut, Jalan Besar Jerteh, Jerteh, Terengganu')
        ->assertDontSee('5.73510, 102.49510');

    $legacyLog->refresh();
    expect($legacyLog->clock_in_location)->toBe('Pejabat PPK Besut, Jalan Besar Jerteh, Jerteh, Terengganu');
    expect($legacyLog->clock_out_location)->toBe('Pejabat PPK Besut, Jalan Besar Jerteh, Jerteh, Terengganu');

    session()->flush();
    app(BranchContext::class)->setBranch($ppn);

    $this->actingAs($hrPpn)->get("/admin/{$ppn->code}/attendance-logs?date=2027-11-10")
        ->assertOk()
        ->assertSee('Masuk & Lokasi')
        ->assertSee('Keluar & Lokasi')
        ->assertSee('Wisma Peladang, Jalan Sultan Mohamad, Gong Kapas, Kuala Terengganu')
        ->assertSee('Batu Buruk, Kuala Terengganu, Terengganu');

    $this->actingAs($hrPpn)->get("/admin/{$ppn->code}/attendance-logs?view=logs")
        ->assertOk()
        ->assertSee('Masuk & Lokasi')
        ->assertSee('Keluar & Lokasi')
        ->assertSee('Wisma Peladang, Jalan Sultan Mohamad, Gong Kapas, Kuala Terengganu')
        ->assertSee('Batu Buruk, Kuala Terengganu, Terengganu');
});

it('allows admin to filter attendance by date and department, sort columns, and delete with password confirmation', function (): void {
    /** @var Branch $ppn */
    $ppn = Branch::query()->where('code', 'PPN')->firstOrFail();
    /** @var User $hrPpn */
    $hrPpn = User::query()->where('email', 'hrppn@ppn.test')->firstOrFail();
    /** @var User $staffUser */
    $staffUser = User::query()->where('email', 'staf.bst@ppn.test')->firstOrFail();
    /** @var EmploymentType $permanent */
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    app(BranchContext::class)->setBranch($ppn);

    $deptA = Department::query()->firstOrCreate(
        ['branch_id' => $ppn->getKey(), 'code' => 'DEPT-A'],
        ['name_ms' => 'Bahagian Kewangan Test', 'name_en' => 'Finance Dept Test', 'is_active' => true],
    );
    $deptB = Department::query()->firstOrCreate(
        ['branch_id' => $ppn->getKey(), 'code' => 'DEPT-B'],
        ['name_ms' => 'Bahagian Operasi Test', 'name_en' => 'Operations Dept Test', 'is_active' => true],
    );

    $empA = Employee::query()->create(['full_name' => 'Ali Kewangan', 'ic_no' => '900101-11-5001']);
    $employmentA = Employment::query()->create([
        'branch_id' => $ppn->getKey(),
        'employee_id' => $empA->getKey(),
        'department_id' => $deptA->getKey(),
        'staff_no' => 'PPN-DEL-01',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2024-01-01',
        'current_basic_salary_sen' => 300000,
        'status' => EmploymentStatus::Active,
    ]);

    $empB = Employee::query()->create(['full_name' => 'Badrul Operasi', 'ic_no' => '900101-11-5002']);
    $employmentB = Employment::query()->create([
        'branch_id' => $ppn->getKey(),
        'employee_id' => $empB->getKey(),
        'department_id' => $deptB->getKey(),
        'staff_no' => 'PPN-DEL-02',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2024-01-01',
        'current_basic_salary_sen' => 300000,
        'status' => EmploymentStatus::Active,
    ]);

    $logA1 = AttendanceLog::query()->create([
        'branch_id' => $ppn->getKey(),
        'employment_id' => $employmentA->getKey(),
        'employee_id' => $empA->getKey(),
        'work_date' => '2027-12-01',
        'clock_in_at' => CarbonImmutable::parse('2027-12-01 08:00:00', 'Asia/Kuala_Lumpur'),
        'clock_in_location' => 'Wisma Peladang',
        'is_within_geofence' => true,
        'source' => 'web',
        'status' => AttendanceStatus::Present,
        'late_minutes' => 0,
        'early_leave_minutes' => 0,
    ]);

    $logB1 = AttendanceLog::query()->create([
        'branch_id' => $ppn->getKey(),
        'employment_id' => $employmentB->getKey(),
        'employee_id' => $empB->getKey(),
        'work_date' => '2027-12-02',
        'clock_in_at' => CarbonImmutable::parse('2027-12-02 08:25:00', 'Asia/Kuala_Lumpur'),
        'clock_in_location' => 'Pejabat Operasi',
        'is_within_geofence' => true,
        'source' => 'web',
        'status' => AttendanceStatus::Late,
        'late_minutes' => 25,
        'early_leave_minutes' => 0,
    ]);

    $logA2 = AttendanceLog::query()->create([
        'branch_id' => $ppn->getKey(),
        'employment_id' => $employmentA->getKey(),
        'employee_id' => $empA->getKey(),
        'work_date' => '2027-12-03',
        'clock_in_at' => CarbonImmutable::parse('2027-12-03 08:05:00', 'Asia/Kuala_Lumpur'),
        'clock_in_location' => 'Wisma Peladang',
        'is_within_geofence' => true,
        'source' => 'web',
        'status' => AttendanceStatus::Present,
        'late_minutes' => 5,
        'early_leave_minutes' => 0,
    ]);

    // Staff cannot delete attendance logs
    expect(Gate::forUser($staffUser)->allows('delete', $logA1))->toBeFalse();

    $this->actingAs($hrPpn);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($ppn);
    app(BranchContext::class)->setBranch($ppn);
    app(PermissionRegistrar::class)->setPermissionsTeamId($ppn->getKey());

    // 1. Date filter + Department filter + Sort by columns
    Livewire::test(ListAttendanceLogs::class)
        ->set('activeView', 'logs')
        ->filterTable('work_date', [
            'date_from' => '2027-12-01',
            'date_until' => '2027-12-02',
        ])
        ->assertCanSeeTableRecords([$logA1, $logB1])
        ->assertCanNotSeeTableRecords([$logA2])
        ->resetTableFilters()
        ->filterTable('department_id', (string) $deptA->getKey())
        ->assertCanSeeTableRecords([$logA1, $logA2])
        ->assertCanNotSeeTableRecords([$logB1])
        ->resetTableFilters()
        ->sortTable('employee.full_name', 'asc')
        ->assertCanSeeTableRecords([$logA1, $logA2, $logB1])
        ->sortTable('employment.department.localized_name', 'desc')
        ->assertCanSeeTableRecords([$logB1, $logA1, $logA2])
        ->sortTable('late_minutes', 'desc')
        ->assertCanSeeTableRecords([$logB1, $logA2, $logA1], inOrder: true);

    // 2. Wrong password blocks delete
    Livewire::test(ListAttendanceLogs::class)
        ->set('activeView', 'logs')
        ->callTableAction('delete', $logA1, data: [
            'current_password' => 'WrongPassword123!',
        ])
        ->assertHasTableActionErrors(['current_password']);

    expect(AttendanceLog::query()->find($logA1->getKey()))->not->toBeNull();

    // 3. Correct admin password deletes record and logs deletion
    Livewire::test(ListAttendanceLogs::class)
        ->set('activeView', 'logs')
        ->callTableAction('delete', $logA1, data: [
            'current_password' => 'Hrppn@2026!',
        ])
        ->assertHasNoTableActionErrors();

    expect(AttendanceLog::query()->find($logA1->getKey()))->toBeNull();

    // 4. Bulk delete also requires valid admin password
    Livewire::test(ListAttendanceLogs::class)
        ->set('activeView', 'logs')
        ->callTableBulkAction('delete', [$logB1, $logA2], data: [
            'current_password' => 'WrongPassword123!',
        ])
        ->assertHasTableBulkActionErrors(['current_password']);

    expect(AttendanceLog::query()->find($logB1->getKey()))->not->toBeNull();

    Livewire::test(ListAttendanceLogs::class)
        ->set('activeView', 'logs')
        ->callTableBulkAction('delete', [$logB1, $logA2], data: [
            'current_password' => 'Hrppn@2026!',
        ])
        ->assertHasNoTableBulkActionErrors();

    expect(AttendanceLog::query()->find($logB1->getKey()))->toBeNull();
    expect(AttendanceLog::query()->find($logA2->getKey()))->toBeNull();
});

it('displays daily attendance by date including not-checked-in and on-leave staff with department and status filters', function (): void {
    /** @var Branch $ppn */
    $ppn = Branch::query()->where('code', 'PPN')->firstOrFail();
    /** @var User $hrPpn */
    $hrPpn = User::query()->where('email', 'hrppn@ppn.test')->firstOrFail();
    /** @var EmploymentType $permanent */
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    app(BranchContext::class)->setBranch($ppn);

    $deptIt = Department::query()->firstOrCreate(
        ['branch_id' => $ppn->getKey(), 'code' => 'IT-DAILY'],
        ['name_ms' => 'Unit IT Harian', 'name_en' => 'Daily IT Unit', 'is_active' => true],
    );

    $empCheckedIn = Employee::query()->create(['full_name' => 'Aiman Hadir', 'ic_no' => '910101-11-6001']);
    $employmentCheckedIn = Employment::query()->create([
        'branch_id' => $ppn->getKey(),
        'employee_id' => $empCheckedIn->getKey(),
        'department_id' => $deptIt->getKey(),
        'staff_no' => 'PPN-DAY-01',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2024-01-01',
        'current_basic_salary_sen' => 300000,
        'status' => EmploymentStatus::Active,
    ]);

    $empNotCheckedIn = Employee::query()->create(['full_name' => 'Zul Tak Check In', 'ic_no' => '910101-11-6002']);
    Employment::query()->create([
        'branch_id' => $ppn->getKey(),
        'employee_id' => $empNotCheckedIn->getKey(),
        'department_id' => $deptIt->getKey(),
        'staff_no' => 'PPN-DAY-02',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2024-01-01',
        'current_basic_salary_sen' => 300000,
        'status' => EmploymentStatus::Active,
    ]);

    $empOnLeave = Employee::query()->create(['full_name' => 'Siti Bercuti', 'ic_no' => '910101-11-6003']);
    $employmentOnLeave = Employment::query()->create([
        'branch_id' => $ppn->getKey(),
        'employee_id' => $empOnLeave->getKey(),
        'department_id' => $deptIt->getKey(),
        'staff_no' => 'PPN-DAY-03',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2024-01-01',
        'current_basic_salary_sen' => 300000,
        'status' => EmploymentStatus::Active,
    ]);

    $targetDate = '2027-12-08';

    $checkedInLog = AttendanceLog::query()->create([
        'branch_id' => $ppn->getKey(),
        'employment_id' => $employmentCheckedIn->getKey(),
        'employee_id' => $empCheckedIn->getKey(),
        'work_date' => $targetDate,
        'clock_in_at' => CarbonImmutable::parse("{$targetDate} 08:12:00", 'Asia/Kuala_Lumpur'),
        'clock_in_location' => 'Wisma Peladang PPN',
        'is_within_geofence' => true,
        'source' => 'web',
        'status' => AttendanceStatus::Late,
        'late_minutes' => 12,
        'early_leave_minutes' => 0,
    ]);

    /** @var LeaveType $annual */
    $annual = LeaveType::query()->where('branch_id', $ppn->getKey())->where('code', 'AL')->firstOrFail();

    LeaveApplication::query()->create([
        'branch_id' => $ppn->getKey(),
        'employment_id' => $employmentOnLeave->getKey(),
        'employee_id' => $empOnLeave->getKey(),
        'leave_type_id' => $annual->getKey(),
        'start_date' => $targetDate,
        'end_date' => $targetDate,
        'days_count' => 1.0,
        'reason' => 'Cuti rehat',
        'status' => LeaveStatus::Approved,
        'applied_at' => now(),
    ]);

    $this->actingAs($hrPpn);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($ppn);
    app(BranchContext::class)->setBranch($ppn);
    app(PermissionRegistrar::class)->setPermissionsTeamId($ppn->getKey());

    Livewire::test(ListAttendanceLogs::class)
        ->set('selectedDate', $targetDate)
        ->set('selectedDepartment', (string) $deptIt->getKey())
        ->assertSee('Aiman Hadir')
        ->assertSee('Wisma Peladang PPN')
        ->assertSee('Zul Tak Check In')
        ->assertSee('Tidak Check In')
        ->assertSee('Siti Bercuti')
        ->assertSee('Cuti Tahunan')
        ->call('filterByStatus', 'not_checked_in')
        ->assertSee('Zul Tak Check In')
        ->assertDontSee('Aiman Hadir')
        ->assertDontSee('Siti Bercuti')
        ->call('filterByStatus', 'on_leave')
        ->assertSee('Siti Bercuti')
        ->assertDontSee('Zul Tak Check In')
        ->call('filterByStatus', '')
        ->call('sortDailyBy', 'clock_in')
        ->assertSee('Aiman Hadir')
        ->callAction('deleteDailyLog', data: ['current_password' => 'WrongPassword'], arguments: ['logId' => $checkedInLog->getKey()])
        ->assertHasActionErrors(['current_password']);

    expect(AttendanceLog::query()->find($checkedInLog->getKey()))->not->toBeNull();

    Livewire::test(ListAttendanceLogs::class)
        ->set('selectedDate', $targetDate)
        ->callAction('deleteDailyLog', data: ['current_password' => 'Hrppn@2026!'], arguments: ['logId' => $checkedInLog->getKey()])
        ->assertHasNoActionErrors();

    expect(AttendanceLog::query()->find($checkedInLog->getKey()))->toBeNull();
});
