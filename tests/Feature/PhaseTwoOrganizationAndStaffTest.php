<?php

declare(strict_types=1);

use App\Actions\Employee\ApproveBranchTransferAction;
use App\Actions\Employee\RequestBranchTransferAction;
use App\Actions\Employee\TerminateEmploymentAction;
use App\Actions\Employee\UpdateBasicSalaryAction;
use App\Enums\DocumentCategory;
use App\Enums\EmploymentStatus;
use App\Enums\SalaryChangeReason;
use App\Enums\ServiceEventType;
use App\Enums\SystemRole;
use App\Enums\TerminationReason;
use App\Enums\TransferStatus;
use App\Exports\EmployeeTemplateExport;
use App\Filament\Resources\Employments\Pages\CreateEmployment;
use App\Filament\Resources\Employments\Pages\EditEmployment;
use App\Filament\Resources\Employments\Pages\ListEmployments;
use App\Filament\Resources\Employments\Pages\ViewEmployment;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Imports\EmployeesImport;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\Employment;
use App\Models\EmploymentType;
use App\Models\Position;
use App\Models\SalaryHistory;
use App\Models\ServiceEvent;
use App\Models\User;
use App\Support\BranchContext;
use App\Support\MalaysianIcParser;
use Database\Seeders\BranchSeeder;
use Database\Seeders\EmploymentTypeSeeder;
use Database\Seeders\OrganizationSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\SettingSeeder;
use Database\Seeders\UserSeeder;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RoleAndPermissionSeeder::class,
        UserSeeder::class,
        SettingSeeder::class,
        EmploymentTypeSeeder::class,
        OrganizationSeeder::class,
    ]);
});

it('encrypts PDPA fields in database and enforces global IC uniqueness', function (): void {
    /** @var Employee $employee */
    $employee = Employee::query()->create([
        'full_name' => 'Ali bin Abu',
        'ic_no' => '880101-11-5111',
        'income_tax_no' => 'SG99887766',
        'bank_name' => 'Bank Islam',
        'bank_account_no' => '13017020998877',
    ]);

    $raw = DB::table('employees')->where('id', $employee->getKey())->first();
    expect($raw)->not->toBeNull();
    expect($raw->ic_no)->not->toBe('880101-11-5111');
    expect($raw->income_tax_no)->not->toBe('SG99887766');
    expect($raw->bank_account_no)->not->toBe('13017020998877');
    expect($raw->ic_no_hash)->toBe(MalaysianIcParser::hash('880101115111'));

    expect($employee->fresh()->ic_no)->toBe('880101-11-5111');
    expect($employee->fresh()->masked_ic)->toBe('XXXXXX-XX-5111');
    expect($employee->fresh()->masked_bank_account)->toBe('••••••••••8877');

    expect(fn () => Employee::query()->create([
        'full_name' => 'Duplicate IC',
        'ic_no' => '880101115111',
    ]))->toThrow(QueryException::class);
});

it('operates completely without grades and tracks position vacancies', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    $context = app(BranchContext::class);
    $context->setBranch($besut);

    /** @var Position $position */
    $position = Position::query()->where('code', 'MGR')->firstOrFail();
    /** @var EmploymentType $permanent */
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    expect($position->grade_id)->toBeNull();
    expect($position->approved_headcount)->toBe(1);
    expect($position->vacancyCount())->toBe(1);

    $employee = Employee::query()->create([
        'full_name' => 'Pengurus Besut',
        'ic_no' => '820410-11-5123',
    ]);

    Employment::query()->create([
        'employee_id' => $employee->getKey(),
        'staff_no' => 'PPKBESUT-0001',
        'position_id' => $position->getKey(),
        'grade_id' => null,
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2026-01-01',
        'current_basic_salary_sen' => 480000,
        'status' => EmploymentStatus::Active,
    ]);

    expect($position->filledHeadcount())->toBe(1);
    expect($position->vacancyCount())->toBe(0);
});

it('strictly isolates staff records, organization units, and private document signed URLs across branches', function (): void {
    Storage::fake('private');

    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var Branch $kemaman */
    $kemaman = Branch::query()->where('code', 'PPKKEMAMAN')->firstOrFail();

    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    $besutAdmin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    /** @var User $kemamanAdmin */
    $kemamanAdmin = User::query()->where('email', 'admin.kmn@ppn.test')->firstOrFail();
    $kemamanAdmin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    /** @var EmploymentType $permanent */
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    $context = app(BranchContext::class);

    $context->setBranch($besut);
    $empBst = Employee::query()->create(['full_name' => 'Staf Besut Satu', 'ic_no' => '910101-11-5001']);
    $employmentBst = Employment::query()->create([
        'employee_id' => $empBst->getKey(),
        'staff_no' => 'PPKBESUT-0001',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2026-01-01',
        'current_basic_salary_sen' => 250000,
        'status' => EmploymentStatus::Active,
    ]);

    $context->setBranch($kemaman);
    $empKmn = Employee::query()->create(['full_name' => 'Staf Kemaman Satu', 'ic_no' => '920202-11-5002']);
    $employmentKmn = Employment::query()->create([
        'employee_id' => $empKmn->getKey(),
        'staff_no' => 'PPKKEMAMAN-0001',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2026-01-01',
        'current_basic_salary_sen' => 270000,
        'status' => EmploymentStatus::Active,
    ]);

    Storage::disk('private')->put('employee-documents/kmn-ic.pdf', 'dummy-pdf-bytes');
    $docKmn = EmployeeDocument::query()->create([
        'employee_id' => $empKmn->getKey(),
        'category' => DocumentCategory::IcCopy,
        'title' => 'Salinan KP Kemaman',
        'disk' => 'private',
        'file_path' => 'employee-documents/kmn-ic.pdf',
        'original_filename' => 'kmn-ic.pdf',
        'file_size' => 15,
    ]);
    $context->clear();

    // Livewire table isolation
    $this->actingAs($besutAdmin);
    Filament::setTenant($besut);
    $context->setBranch($besut);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    Livewire::test(ListEmployments::class)
        ->assertCanSeeTableRecords([$employmentBst])
        ->assertCanNotSeeTableRecords([$employmentKmn]);

    // HTTP cross-tenant access blocked
    $this->actingAs($besutAdmin)
        ->get("/admin/{$besut->code}/employments")
        ->assertOk();

    $this->actingAs($besutAdmin)
        ->get("/admin/{$kemaman->code}/employments")
        ->assertNotFound();

    // Private document signed URL isolation
    $signedUrl = $docKmn->getSignedDownloadUrl();
    $unsignedUrl = route('employee-documents.download', ['document' => $docKmn->getKey()]);

    $this->actingAs($kemamanAdmin)->get($unsignedUrl)->assertForbidden();
    $this->actingAs($besutAdmin)->get($signedUrl)->assertForbidden();
    $this->actingAs($kemamanAdmin)->get($signedUrl)->assertOk();
});

it('tracks salary history and service events via UpdateBasicSalaryAction', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var EmploymentType $permanent */
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);
    $employee = Employee::query()->create(['full_name' => 'Gaji Staf', 'ic_no' => '930303-11-5003']);
    $employment = Employment::query()->create([
        'employee_id' => $employee->getKey(),
        'staff_no' => 'PPKBESUT-0010',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2025-01-01',
        'current_basic_salary_sen' => 220000,
        'status' => EmploymentStatus::Active,
    ]);

    app(UpdateBasicSalaryAction::class)->execute(
        employment: $employment,
        newAmountSen: 245000,
        effectiveDate: now(),
        reason: SalaryChangeReason::AnnualIncrement,
        notes: 'Kenaikan tahunan 2026',
    );

    expect($employment->fresh()->current_basic_salary_sen)->toBe(245000);
    expect(SalaryHistory::query()->where('employment_id', $employment->getKey())->count())->toBe(1);
    expect(
        ServiceEvent::query()
            ->where('employment_id', $employment->getKey())
            ->where('event_type', ServiceEventType::AnnualIncrement->value)
            ->exists()
    )->toBeTrue();
});

it('executes full branch transfer workflow from branch request to Super Admin approval and archiving', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var Branch $kemaman */
    $kemaman = Branch::query()->where('code', 'PPKKEMAMAN')->firstOrFail();

    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    /** @var User $hrPpn */
    $hrPpn = User::query()->where('email', 'hrppn@ppn.test')->firstOrFail();
    /** @var User $superAdmin */
    $superAdmin = User::query()->where('email', 'superadmin@ppn.test')->firstOrFail();

    /** @var EmploymentType $permanent */
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);
    $employee = Employee::query()->create(['full_name' => 'Staf Bertukar', 'ic_no' => '940404-11-5004']);
    $fromEmployment = Employment::query()->create([
        'employee_id' => $employee->getKey(),
        'staff_no' => 'PPKBESUT-0020',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2024-01-01',
        'current_basic_salary_sen' => 300000,
        'status' => EmploymentStatus::Active,
    ]);

    $transfer = app(RequestBranchTransferAction::class)->execute(
        fromEmployment: $fromEmployment,
        toBranch: $kemaman,
        effectiveDate: now(),
        requestedBy: $besutAdmin,
        reason: 'Keperluan operasi di Kemaman',
    );

    expect($transfer->status)->toBe(TransferStatus::Pending);

    // Branch admin and HR PPN cannot approve cross-branch transfers
    expect(fn () => app(ApproveBranchTransferAction::class)->approve($transfer, $besutAdmin))
        ->toThrow(LogicException::class);
    expect(fn () => app(ApproveBranchTransferAction::class)->approve($transfer, $hrPpn))
        ->toThrow(LogicException::class);

    // Super Admin approves transfer
    $approved = app(ApproveBranchTransferAction::class)->approve($transfer, $superAdmin, 'Diluluskan Admin Sistem');

    expect($approved->status)->toBe(TransferStatus::Approved);
    expect($fromEmployment->fresh()->status)->toBe(EmploymentStatus::Transferred);
    expect($fromEmployment->fresh()->is_archived)->toBeTrue();
    expect($besutAdmin->can('update', $fromEmployment->fresh()))->toBeFalse();

    // Archived employment cannot change salary
    expect(fn () => app(UpdateBasicSalaryAction::class)->execute(
        employment: $fromEmployment->fresh(),
        newAmountSen: 350000,
        effectiveDate: now(),
        reason: SalaryChangeReason::Adjustment,
    ))->toThrow(LogicException::class);

    app(BranchContext::class)->clear();
    $newEmployment = $approved->toEmployment;
    expect($newEmployment)->not->toBeNull();
    expect($newEmployment?->branch_id)->toBe($kemaman->getKey());
    expect($newEmployment?->staff_no)->toStartWith('PPKKEMAMAN-');
    expect($newEmployment?->current_basic_salary_sen)->toBe(300000);
    expect($newEmployment?->is_archived)->toBeFalse();
});

it('terminates employment with offboarding checklist and termination service event', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var EmploymentType $permanent */
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);
    $employee = Employee::query()->create(['full_name' => 'Staf Tamat', 'ic_no' => '800505-11-5005']);
    $employment = Employment::query()->create([
        'employee_id' => $employee->getKey(),
        'staff_no' => 'PPKBESUT-0030',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2020-01-01',
        'current_basic_salary_sen' => 350000,
        'status' => EmploymentStatus::Active,
    ]);

    $terminated = app(TerminateEmploymentAction::class)->execute(
        employment: $employment,
        terminatedAt: now(),
        reason: TerminationReason::Resigned,
        notes: 'Notis 1 bulan dipenuhi',
        offboardingChecklist: ['assets_returned' => true, 'clearance_signed' => true],
    );

    expect($terminated->status)->toBe(EmploymentStatus::Terminated);
    expect($terminated->termination_reason)->toBe(TerminationReason::Resigned);
    expect($terminated->offboarding_checklist)->toBe(['assets_returned' => true, 'clearance_signed' => true]);
    expect(
        ServiceEvent::query()
            ->where('employment_id', $employment->getKey())
            ->where('event_type', ServiceEventType::Termination->value)
            ->exists()
    )->toBeTrue();
});

it('exports Excel template and imports valid staff rows while collecting validation errors', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    app(BranchContext::class)->setBranch($besut);

    /** @var Department $dept */
    $dept = Department::query()->where('code', 'ADM')->firstOrFail();

    $binary = Excel::raw(new EmployeeTemplateExport, Maatwebsite\Excel\Excel::XLSX);
    expect(strlen($binary))->toBeGreaterThan(100);

    $import = new EmployeesImport($besut);
    $rows = new Collection([
        new Collection([
            'full_name' => 'Import Sah',
            'ic_no' => '950615-11-5123',
            'passport_no' => '',
            'staff_no' => '',
            'employment_type_code' => 'PERMANENT',
            'department_code' => $dept->code,
            'position_code' => 'CLK',
            'joined_at' => '2026-02-01',
            'basic_salary_rm' => '2400.00',
            'phone' => '012-3456789',
            'personal_email' => 'import@ppn.test',
            'marital_status' => 'single',
        ]),
        new Collection([
            'full_name' => 'Import Ralat IC',
            'ic_no' => '999999-11-5123',
            'passport_no' => '',
            'staff_no' => '',
            'employment_type_code' => 'PERMANENT',
            'joined_at' => '2026-02-01',
            'basic_salary_rm' => '2400.00',
        ]),
    ]);

    $import->collection($rows);

    expect($import->importedCount)->toBe(1);
    expect($import->rowErrors)->toHaveCount(1);

    $importedEmployment = Employment::query()
        ->whereHas('employee', fn ($q) => $q->where('ic_no_hash', MalaysianIcParser::hash('950615115123')))
        ->first();

    expect($importedEmployment)->not->toBeNull();
    expect($importedEmployment?->current_basic_salary_sen)->toBe(240000);
    expect($importedEmployment?->department_id)->toBe($dept->getKey());
});

it('prevents branch admin from discovering another branch records via global search or direct resource URLs', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var Branch $kemaman */
    $kemaman = Branch::query()->where('code', 'PPKKEMAMAN')->firstOrFail();

    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    $besutAdmin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    /** @var EmploymentType $permanent */
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    $context = app(BranchContext::class);

    $context->setBranch($besut);
    $empBst = Employee::query()->create(['full_name' => 'Zainal Besut', 'ic_no' => '910808-11-5011']);
    Employment::query()->create([
        'employee_id' => $empBst->getKey(),
        'staff_no' => 'PPKBESUT-0901',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2026-01-01',
        'current_basic_salary_sen' => 250000,
        'status' => EmploymentStatus::Active,
    ]);

    $context->setBranch($kemaman);
    $empKmn = Employee::query()->create(['full_name' => 'Rahsia Kemaman', 'ic_no' => '920909-11-5022']);
    $employmentKmn = Employment::query()->create([
        'employee_id' => $empKmn->getKey(),
        'staff_no' => 'PPKKEMAMAN-0902',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2026-01-01',
        'current_basic_salary_sen' => 260000,
        'status' => EmploymentStatus::Active,
    ]);

    // Global Search as Besut Admin must not return Kemaman branch, staff, or users
    $this->actingAs($besutAdmin);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($besut);
    $context->setBranch($besut);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    foreach (['Rahsia Kemaman', 'PPKKEMAMAN', 'Kemaman'] as $queryTerm) {
        $results = Filament::getGlobalSearchProvider()->getResults($queryTerm);
        $titles = collect($results->getCategories())
            ->flatten()
            ->map(fn ($item): string => $item->title)
            ->all();

        expect($titles)->toBeEmpty();
    }

    // Searching own branch staff name works and returns only Besut
    $ownResults = Filament::getGlobalSearchProvider()->getResults('Zainal Besut');
    $ownTitles = collect($ownResults->getCategories())
        ->flatten()
        ->map(fn ($item): string => $item->title)
        ->all();
    expect($ownTitles)->toContain('PPKBESUT-0901');

    // Direct URLs to Kemaman branch resources are blocked
    foreach ([
        "/admin/{$kemaman->code}/employments",
        "/admin/{$kemaman->code}/employments/{$employmentKmn->getKey()}",
        "/admin/{$kemaman->code}/employments/{$employmentKmn->getKey()}/edit",
        "/admin/{$kemaman->code}/departments",
        "/admin/{$kemaman->code}/units",
        "/admin/{$kemaman->code}/positions",
        "/admin/{$kemaman->code}/branch-transfers",
    ] as $forbiddenUrl) {
        $this->actingAs($besutAdmin)->get($forbiddenUrl)->assertNotFound();
    }
});

it('allows Super Admin state-wide directory access while isolating HR PPN strictly to PPN', function (): void {
    /** @var Branch $ppn */
    $ppn = Branch::query()->where('code', 'PPN')->firstOrFail();
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var Branch $kemaman */
    $kemaman = Branch::query()->where('code', 'PPKKEMAMAN')->firstOrFail();

    /** @var User $hrPpn */
    $hrPpn = User::query()->where('email', 'hrppn@ppn.test')->firstOrFail();
    $hrPpn->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    /** @var User $superAdmin */
    $superAdmin = User::query()->where('email', 'superadmin@ppn.test')->firstOrFail();
    $superAdmin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    /** @var EmploymentType $permanent */
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    $context = app(BranchContext::class);

    $context->setBranch($ppn);
    $empPpn = Employee::query()->create(['full_name' => 'Staf Ibu Pejabat', 'ic_no' => '900101-11-5011']);
    $employmentPpn = Employment::query()->create([
        'employee_id' => $empPpn->getKey(),
        'staff_no' => 'PPN-0001',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2026-01-01',
        'current_basic_salary_sen' => 300000,
        'status' => EmploymentStatus::Active,
    ]);

    $context->setBranch($besut);
    $empBst = Employee::query()->create(['full_name' => 'Staf Besut HQ View', 'ic_no' => '910202-11-5012']);
    $employmentBst = Employment::query()->create([
        'employee_id' => $empBst->getKey(),
        'staff_no' => 'PPKBESUT-0099',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2026-01-01',
        'current_basic_salary_sen' => 250000,
        'status' => EmploymentStatus::Active,
    ]);

    $context->setBranch($kemaman);
    $empKmn = Employee::query()->create(['full_name' => 'Staf Kemaman HQ View', 'ic_no' => '920303-11-5013']);
    $employmentKmn = Employment::query()->create([
        'employee_id' => $empKmn->getKey(),
        'staff_no' => 'PPKKEMAMAN-0099',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2026-01-01',
        'current_basic_salary_sen' => 260000,
        'status' => EmploymentStatus::Active,
    ]);

    // HR PPN only sees PPN staff on PPN tenant and cannot switch into PPK tenants
    $this->actingAs($hrPpn);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($ppn);
    $context->setBranch($ppn);
    app(PermissionRegistrar::class)->setPermissionsTeamId($ppn->getKey());

    Livewire::test(ListEmployments::class)
        ->assertCanSeeTableRecords([$employmentPpn])
        ->assertCanNotSeeTableRecords([$employmentBst, $employmentKmn]);

    $this->actingAs($hrPpn)
        ->get("/admin/{$besut->code}/employments")
        ->assertNotFound();

    // Super Admin on PPN HQ can view PPN tab, switch PPK tabs, or view all branches
    $this->actingAs($superAdmin);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($ppn);
    $context->setBranch($ppn);
    app(PermissionRegistrar::class)->setPermissionsTeamId($ppn->getKey());

    Livewire::test(ListEmployments::class)
        ->assertSet('activeTab', 'PPN')
        ->assertCanSeeTableRecords([$employmentPpn])
        ->assertCanNotSeeTableRecords([$employmentBst, $employmentKmn])
        ->set('activeTab', 'PPKBESUT')
        ->assertCanSeeTableRecords([$employmentBst])
        ->assertCanNotSeeTableRecords([$employmentPpn, $employmentKmn])
        ->set('activeTab', 'PPKKEMAMAN')
        ->assertCanSeeTableRecords([$employmentKmn])
        ->assertCanNotSeeTableRecords([$employmentPpn, $employmentBst])
        ->set('activeTab', 'all')
        ->assertCanSeeTableRecords([$employmentPpn, $employmentBst, $employmentKmn]);
});

it('uploads and loads employee profile photo in personal information', function (): void {
    Storage::fake('public');

    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    $besutAdmin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    /** @var EmploymentType $permanent */
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    $context = app(BranchContext::class);
    $context->setBranch($besut);

    $employee = Employee::query()->create([
        'full_name' => 'Staf Gambar Profil',
        'ic_no' => '930808-11-5055',
    ]);
    $employment = Employment::query()->create([
        'employee_id' => $employee->getKey(),
        'staff_no' => 'PPKBESUT-0555',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2026-01-01',
        'current_basic_salary_sen' => 280000,
        'status' => EmploymentStatus::Active,
    ]);

    $this->actingAs($besutAdmin);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($besut);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    $photo = UploadedFile::fake()->image('avatar.png', 200, 200);

    Livewire::test(EditEmployment::class, ['record' => $employment->getRouteKey()])
        ->fillForm([
            'employee_data.photo_path' => $photo,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $savedPath = $employee->fresh()?->photo_path;
    expect($savedPath)->not->toBeNull();
    expect($savedPath)->toStartWith('employee-photos/');
    Storage::disk('public')->assertExists((string) $savedPath);

    Livewire::test(ViewEmployment::class, ['record' => $employment->getRouteKey()])
        ->assertFormSet([
            'employee_data.photo_path' => $savedPath,
        ]);
});

it('allows appointed PPK branch admin to register and update staff for their own PPK and allows appointing PPK admins from PPN', function (): void {
    /** @var Branch $ppn */
    $ppn = Branch::query()->where('code', 'PPN')->firstOrFail();
    /** @var Branch $ktg */
    $ktg = Branch::query()->where('code', 'PPKKTERENGGANU')->firstOrFail();
    /** @var Branch $kemaman */
    $kemaman = Branch::query()->where('code', 'PPKKEMAMAN')->firstOrFail();
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();

    /** @var User $ktgAdmin */
    $ktgAdmin = User::query()->where('email', 'admin.ktg@ppn.test')->firstOrFail();
    $ktgAdmin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    /** @var User $superAdmin */
    $superAdmin = User::query()->where('email', 'superadmin@ppn.test')->firstOrFail();
    $superAdmin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    /** @var User $staffUser */
    $staffUser = User::query()->where('email', 'staf.bst@ppn.test')->firstOrFail();

    /** @var EmploymentType $permanent */
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    Filament::setCurrentPanel(Filament::getPanel('admin'));

    // Appointed PPK Kuala Terengganu admin registers and updates staff in PPKKTERENGGANU
    $this->actingAs($ktgAdmin);
    Filament::setTenant($ktg);
    app(BranchContext::class)->setBranch($ktg);
    app(PermissionRegistrar::class)->setPermissionsTeamId($ktg->getKey());

    Livewire::test(CreateEmployment::class)
        ->fillForm([
            'employee_data.full_name' => 'Staf Baharu Kuala Terengganu',
            'employee_data.ic_no' => '940715-11-5123',
            'employment_type_id' => $permanent->getKey(),
            'joined_at' => '2026-03-01',
            'current_basic_salary_rm' => '2600.00',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    /** @var Employment|null $created */
    $created = Employment::query()->where('staff_no', 'PPKKTERENGGANU-0001')->first();
    expect($created)->not->toBeNull();
    expect($created?->branch_id)->toBe($ktg->getKey());

    Livewire::test(EditEmployment::class, ['record' => $created?->getRouteKey()])
        ->fillForm([
            'employee_data.phone' => '019-9998877',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($created?->employee->fresh()?->phone)->toBe('019-9998877');

    // Super Admin can appoint a new PPK Kemaman admin from PPN without granting PPN access
    $this->actingAs($superAdmin);
    Filament::setTenant($ppn);
    app(BranchContext::class)->setBranch($ppn);
    app(PermissionRegistrar::class)->setPermissionsTeamId($ppn->getKey());

    Livewire::test(CreateUser::class)
        ->fillForm([
            'name' => 'Admin Baharu Kemaman',
            'email' => 'admin2.kmn@ppn.test',
            'password' => 'Hrppn@2026!Secure',
            'role_name' => SystemRole::BranchAdmin->value,
            'branches' => [$kemaman->getKey()],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    /** @var User $appointed */
    $appointed = User::query()->where('email', 'admin2.kmn@ppn.test')->firstOrFail();
    expect($appointed->canAccessTenant($kemaman))->toBeTrue();
    expect($appointed->canAccessTenant($ppn))->toBeFalse();

    app(PermissionRegistrar::class)->setPermissionsTeamId($kemaman->getKey());
    $appointed->unsetRelation('roles')->unsetRelation('permissions');
    expect($appointed->hasRole(SystemRole::BranchAdmin->value))->toBeTrue();
    expect($appointed->can('Create:Employment'))->toBeTrue();
    expect($appointed->can('Update:Employment'))->toBeTrue();

    // Standard User role cannot access staff directory management or creation
    $this->actingAs($staffUser)
        ->get("/admin/{$besut->code}/employments")
        ->assertForbidden();

    $this->actingAs($staffUser)
        ->get("/admin/{$besut->code}/employments/create")
        ->assertForbidden();
});
