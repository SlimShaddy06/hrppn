<?php

declare(strict_types=1);

use App\Enums\AttendanceStatus;
use App\Enums\ClaimStatus;
use App\Enums\EmploymentStatus;
use App\Enums\PayrollStatus;
use App\Models\Branch;
use App\Models\Claim;
use App\Models\ClaimType;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\Employment;
use App\Models\EmploymentType;
use App\Models\LetterTemplate;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\Attendance\AttendanceService;
use App\Services\Claim\ClaimService;
use App\Services\Letter\LetterGeneratorService;
use App\Services\Payroll\PayrollRunnerService;
use App\Support\BranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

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
    $this->actingAs($besutAdmin)->get("/admin/{$besut->code}/claims")->assertOk();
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
