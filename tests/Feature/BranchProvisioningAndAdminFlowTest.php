<?php

declare(strict_types=1);

use App\Enums\BranchType;
use App\Enums\SystemRole;
use App\Filament\Pages\ApplyTimeOff;
use App\Filament\Pages\Auth\Login;
use App\Filament\Resources\Branches\Pages\CreateBranch;
use App\Filament\Resources\Branches\Pages\EditBranch;
use App\Filament\Resources\Employments\Pages\CreateEmployment;
use App\Filament\Resources\Employments\Pages\EditEmployment;
use App\Filament\Resources\Employments\Pages\ListEmployments;
use App\Filament\Resources\MyClaims\Pages\CreateMyClaim;
use App\Filament\Resources\MyLeaves\Pages\CreateMyLeave;
use App\Filament\Resources\MyOvertimes\Pages\CreateMyOvertime;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Models\Branch;
use App\Models\ClaimType;
use App\Models\Department;
use App\Models\Employment;
use App\Models\EmploymentType;
use App\Models\LeavePolicy;
use App\Models\LeaveType;
use App\Models\Position;
use App\Models\User;
use App\Support\BranchContext;
use Database\Seeders\BranchSeeder;
use Database\Seeders\EmploymentTypeSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\SettingSeeder;
use Database\Seeders\UserSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RoleAndPermissionSeeder::class,
        UserSeeder::class,
        SettingSeeder::class,
        EmploymentTypeSeeder::class,
    ]);
});

it('allows god admin to create a new PPK branch with its admin and lets that admin login with IC, create staff, and update staff', function (): void {
    /** @var Branch $ppn */
    $ppn = Branch::query()->where('code', 'PPN')->firstOrFail();
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var EmploymentType $permanent */
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    /** @var User $superAdmin */
    $superAdmin = User::query()->where('email', 'superadmin@ppn.test')->firstOrFail();
    $superAdmin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    $this->actingAs($superAdmin);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($ppn);
    app(BranchContext::class)->setBranch($ppn);
    app(PermissionRegistrar::class)->setPermissionsTeamId($ppn->getKey());

    $this->get("/admin/{$ppn->code}/branches/create")->assertOk();

    Livewire::test(CreateBranch::class)
        ->fillForm([
            'type' => BranchType::PPK->value,
            'code' => 'PPKSGMANIK',
            'name' => 'PPK SUNGAI MANIK',
            'state_code' => 'PRK',
            'is_active' => true,
            'weekend_days' => ['saturday', 'sunday'],
            'create_branch_admin' => true,
            'admin_name' => '',
            'admin_ic_no' => '880515-08-5123',
            'admin_email' => 'admin.sgmanik@ppn.test',
            'admin_password' => 'SgManik@2026!',
            'admin_password_confirmation' => 'SgManik@2026!',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    /** @var Branch $sgManik */
    $sgManik = Branch::query()->where('code', 'PPKSGMANIK')->firstOrFail();
    /** @var User $sgManikAdmin */
    $sgManikAdmin = User::query()
        ->withoutGlobalScopes()
        ->where('email', 'admin.sgmanik@ppn.test')
        ->firstOrFail();

    expect($sgManikAdmin->name)->toBe('Admin PPK SUNGAI MANIK');
    expect($sgManikAdmin->ic_no)->toBe('880515-08-5123');
    expect($sgManikAdmin->employee)->toBeNull();
    expect($sgManikAdmin->canAccessTenant($sgManik))->toBeTrue();
    expect($sgManikAdmin->canAccessTenant($ppn))->toBeFalse();
    expect($sgManikAdmin->canAccessTenant($besut))->toBeFalse();

    // Admin PPK Sungai Manik logs in using NRIC (without dashes) and password
    Auth::logout();
    Filament::setTenant(null, isQuiet: true);
    app(BranchContext::class)->clear();
    Livewire::test(Login::class)
        ->fillForm([
            'email' => '880515085123',
            'password' => 'SgManik@2026!',
        ])
        ->call('authenticate')
        ->assertHasNoFormErrors();

    expect(Auth::id())->toBe($sgManikAdmin->getKey());

    // Admin can access PPK Sungai Manik but not PPN or Besut
    $this->get("/admin/{$sgManik->code}")->assertOk();
    $this->get("/admin/{$sgManik->code}/employments")->assertOk();
    $this->get("/admin/{$ppn->code}")->assertNotFound();
    $this->get("/admin/{$besut->code}")->assertNotFound();

    // Admin creates and updates a staff record in PPK Sungai Manik
    Filament::setTenant($sgManik);
    app(BranchContext::class)->setBranch($sgManik);
    app(PermissionRegistrar::class)->setPermissionsTeamId($sgManik->getKey());

    Livewire::test(CreateEmployment::class)
        ->fillForm([
            'employee_data.full_name' => 'Staf Sungai Manik',
            'employee_data.ic_no' => '950410-08-5211',
            'employment_type_id' => $permanent->getKey(),
            'joined_at' => '2026-05-01',
            'current_basic_salary_rm' => '2400.00',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    /** @var Employment $createdStaff */
    $createdStaff = Employment::query()
        ->withoutGlobalScope('branch')
        ->where('branch_id', $sgManik->getKey())
        ->where('staff_no', 'PPKSGMANIK-0001')
        ->firstOrFail();

    Livewire::test(EditEmployment::class, ['record' => $createdStaff->getRouteKey()])
        ->fillForm([
            'employee_data.phone' => '019-5551234',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($createdStaff->employee->fresh()?->phone)->toBe('019-5551234');
});

it('provisions branch roles automatically when creating a branch without admin and supports IC login for users created via UserResource', function (): void {
    /** @var Branch $ppn */
    $ppn = Branch::query()->where('code', 'PPN')->firstOrFail();
    /** @var User $superAdmin */
    $superAdmin = User::query()->where('email', 'superadmin@ppn.test')->firstOrFail();
    $superAdmin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    $this->actingAs($superAdmin);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($ppn);
    app(BranchContext::class)->setBranch($ppn);
    app(PermissionRegistrar::class)->setPermissionsTeamId($ppn->getKey());

    Livewire::test(CreateBranch::class)
        ->fillForm([
            'type' => BranchType::PPK->value,
            'code' => 'PPKTELUKINTAN',
            'name' => 'PPK TELUK INTAN',
            'state_code' => 'PRK',
            'is_active' => true,
            'weekend_days' => ['saturday', 'sunday'],
            'create_branch_admin' => false,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    /** @var Branch $telukIntan */
    $telukIntan = Branch::query()->where('code', 'PPKTELUKINTAN')->firstOrFail();

    // Now create an admin for PPK Teluk Intan via CreateUser with IC
    Livewire::test(CreateUser::class)
        ->fillForm([
            'name' => 'Admin Teluk Intan',
            'email' => 'admin.telukintan@ppn.test',
            'ic_no' => '870220-08-5319',
            'password' => 'TelukIntan@2026!',
            'locale' => 'ms',
            'is_active' => true,
            'role_name' => SystemRole::BranchAdmin->value,
            'branches' => [(string) $telukIntan->getKey()],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    /** @var User $tiAdmin */
    $tiAdmin = User::query()
        ->withoutGlobalScopes()
        ->where('email', 'admin.telukintan@ppn.test')
        ->firstOrFail();

    app(PermissionRegistrar::class)->setPermissionsTeamId($telukIntan->getKey());
    $tiAdmin->unsetRelation('roles')->unsetRelation('permissions');
    expect($tiAdmin->hasRole(SystemRole::BranchAdmin->value))->toBeTrue();
    expect($tiAdmin->can('Create:Employment'))->toBeTrue();
    expect($tiAdmin->can('Update:Employment'))->toBeTrue();

    Auth::logout();
    Filament::setTenant(null, isQuiet: true);
    app(BranchContext::class)->clear();
    Livewire::test(Login::class)
        ->fillForm([
            'email' => '870220-08-5319',
            'password' => 'TelukIntan@2026!',
        ])
        ->call('authenticate')
        ->assertHasNoFormErrors();

    expect(Auth::id())->toBe($tiAdmin->getKey());
});

it('allows branch admin on a new branch to add department and position inline inside the add staff form', function (): void {
    /** @var Branch $ppn */
    $ppn = Branch::query()->where('code', 'PPN')->firstOrFail();
    /** @var EmploymentType $permanent */
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    /** @var User $superAdmin */
    $superAdmin = User::query()->where('email', 'superadmin@ppn.test')->firstOrFail();
    $superAdmin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    $this->actingAs($superAdmin);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($ppn);
    app(BranchContext::class)->setBranch($ppn);
    app(PermissionRegistrar::class)->setPermissionsTeamId($ppn->getKey());

    Livewire::test(CreateBranch::class)
        ->fillForm([
            'type' => BranchType::PPK->value,
            'code' => 'PPKBAGANDATUK',
            'name' => 'PPK BAGAN DATUK',
            'state_code' => 'PRK',
            'is_active' => true,
            'weekend_days' => ['saturday', 'sunday'],
            'create_branch_admin' => true,
            'admin_name' => 'Admin Bagan Datuk',
            'admin_ic_no' => '890101-08-5111',
            'admin_email' => 'admin.bagandatuk@ppn.test',
            'admin_password' => 'BaganDatuk@2026!',
            'admin_password_confirmation' => 'BaganDatuk@2026!',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    /** @var Branch $baganDatuk */
    $baganDatuk = Branch::query()->where('code', 'PPKBAGANDATUK')->firstOrFail();
    /** @var User $bdAdmin */
    $bdAdmin = User::query()
        ->withoutGlobalScopes()
        ->where('email', 'admin.bagandatuk@ppn.test')
        ->firstOrFail();

    $this->actingAs($bdAdmin);
    Filament::setTenant($baganDatuk);
    app(BranchContext::class)->setBranch($baganDatuk);
    app(PermissionRegistrar::class)->setPermissionsTeamId($baganDatuk->getKey());

    // Inline create department & position from CreateEmployment form
    Livewire::test(CreateEmployment::class)
        ->callAction(
            TestAction::make('createOption')->schemaComponent('department_id'),
            data: [
                'name_ms' => 'Bahagian Operasi Ladang',
                'name_en' => '',
                'code' => '',
            ],
        )
        ->assertHasNoActionErrors()
        ->callAction(
            TestAction::make('createOption')->schemaComponent('position_id'),
            data: [
                'name_ms' => 'Penyelia Ladang',
                'name_en' => '',
                'code' => '',
            ],
        )
        ->assertHasNoActionErrors();

    /** @var Department $createdDept */
    $createdDept = Department::query()->where('name_ms', 'Bahagian Operasi Ladang')->firstOrFail();
    expect($createdDept->branch_id)->toBe($baganDatuk->getKey());
    expect($createdDept->name_en)->toBe('Bahagian Operasi Ladang');
    expect($createdDept->code)->toBe('BOL');

    /** @var Position $createdPos */
    $createdPos = Position::query()->where('name_ms', 'Penyelia Ladang')->firstOrFail();
    expect($createdPos->branch_id)->toBe($baganDatuk->getKey());
    expect($createdPos->code)->toBe('PL');

    // Inline create another department and position inside the Add Staff modal on ListEmployments and submit staff
    Livewire::test(ListEmployments::class)
        ->mountAction('addStaff')
        ->callAction(
            TestAction::make('createOption')->schemaComponent('department_id', 'mountedActionSchema0'),
            data: [
                'name_ms' => 'Bahagian Kewangan',
                'name_en' => 'Finance Division',
                'code' => 'FIN',
            ],
        )
        ->assertHasNoActionErrors()
        ->callAction(
            TestAction::make('createOption')->schemaComponent('position_id', 'mountedActionSchema0'),
            data: [
                'name_ms' => 'Pegawai Akaun',
                'name_en' => 'Accounts Officer',
                'code' => 'ACC',
            ],
        )
        ->assertHasNoActionErrors()
        ->fillForm([
            'full_name' => 'Aminah binti Razak',
            'ic_no' => '930315-08-5222',
            'phone' => '012-7778899',
            'personal_email' => 'aminah.bd@ppn.test',
            'employment_type_id' => $permanent->getKey(),
            'joined_at' => '2026-06-01',
            'current_basic_salary_rm' => '2500.00',
            'create_login_account' => false,
        ])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    /** @var Department $finDept */
    $finDept = Department::query()->where('code', 'FIN')->firstOrFail();
    /** @var Position $accPos */
    $accPos = Position::query()->where('code', 'ACC')->firstOrFail();
    /** @var Employment $staff */
    $staff = Employment::query()->where('staff_no', 'PPKBAGANDATUK-0001')->firstOrFail();
    expect($staff->department_id)->toBe($finDept->getKey());
    expect($staff->position_id)->toBe($accPos->getKey());
});

it('renders inline SVG branch avatars without external ui-avatars and restores uploaded branch logos from logo_data', function (): void {
    /** @var Branch $ppn */
    $ppn = Branch::query()->where('code', 'PPN')->firstOrFail();
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $superAdmin */
    $superAdmin = User::query()->where('email', 'superadmin@ppn.test')->firstOrFail();
    $superAdmin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    $ppnAvatar = $ppn->getFilamentAvatarUrl();
    $besutAvatar = $besut->getFilamentAvatarUrl();

    expect($ppnAvatar)->toStartWith('data:image/svg+xml;utf8,');
    expect(urldecode((string) $ppnAvatar))->toContain('>PPN<');
    expect($besutAvatar)->toStartWith('data:image/svg+xml;utf8,');
    expect(urldecode((string) $besutAvatar))->toContain('>BE<');

    $response = $this->actingAs($superAdmin)
        ->get("/admin/{$ppn->code}")
        ->assertOk()
        ->assertSee('data:image/svg+xml;utf8,', false);

    preg_match('/<img[^>]+fi-tenant-avatar[^>]*>/is', $response->getContent(), $tenantAvatarTag);
    expect($tenantAvatarTag[0] ?? '')->toContain('data:image/svg+xml;utf8,');
    expect($tenantAvatarTag[0] ?? '')->not->toContain('ui-avatars.com');

    Storage::fake('public');
    $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
    Storage::disk('public')->put('branch-logos/ppn-test.png', $pngBytes);

    $ppn->update(['logo_path' => 'branch-logos/ppn-test.png']);
    expect($ppn->fresh()?->logo_data)->not->toBeNull();

    // Simulate ephemeral filesystem wipe and confirm avatar URL restores the file from logo_data
    Storage::disk('public')->delete('branch-logos/ppn-test.png');
    expect(Storage::disk('public')->exists('branch-logos/ppn-test.png'))->toBeFalse();

    $restoredUrl = $ppn->fresh()?->getFilamentAvatarUrl();
    expect($restoredUrl)->toContain('branch-logos/ppn-test.png');
    expect(Storage::disk('public')->exists('branch-logos/ppn-test.png'))->toBeTrue();
});

it('provisions leave types, leave policies, and claim types for new branches so staff can apply for leave immediately', function (): void {
    /** @var Branch $ppn */
    $ppn = Branch::query()->where('code', 'PPN')->firstOrFail();
    /** @var EmploymentType $permanent */
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();
    /** @var User $superAdmin */
    $superAdmin = User::query()->where('email', 'superadmin@ppn.test')->firstOrFail();
    $superAdmin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    $this->actingAs($superAdmin);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($ppn);
    app(BranchContext::class)->setBranch($ppn);
    app(PermissionRegistrar::class)->setPermissionsTeamId($ppn->getKey());

    Livewire::test(CreateBranch::class)
        ->fillForm([
            'type' => BranchType::PPK->value,
            'code' => 'PPKDUNGUN',
            'name' => 'PPK Dungun',
            'state_code' => 'TRG',
            'is_active' => true,
            'weekend_days' => ['friday', 'saturday'],
            'create_branch_admin' => true,
            'admin_name' => 'Admin Dungun',
            'admin_ic_no' => '860412-11-5011',
            'admin_email' => 'admin.dungun@ppn.test',
            'admin_password' => 'Dungun@2026!',
            'admin_password_confirmation' => 'Dungun@2026!',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    /** @var Branch $dungun */
    $dungun = Branch::query()->where('code', 'PPKDUNGUN')->firstOrFail();
    /** @var User $dungunAdmin */
    $dungunAdmin = User::query()
        ->withoutGlobalScopes()
        ->where('email', 'admin.dungun@ppn.test')
        ->firstOrFail();

    expect(LeaveType::query()->withoutGlobalScope('branch')->where('branch_id', $dungun->getKey())->count())->toBe(10);
    expect(LeavePolicy::query()->withoutGlobalScope('branch')->where('branch_id', $dungun->getKey())->count())->toBe(3);
    expect(ClaimType::query()->withoutGlobalScope('branch')->where('branch_id', $dungun->getKey())->count())->toBe(5);

    // Dungun admin registers a staff member with login account in PPKDUNGUN
    $this->actingAs($dungunAdmin);
    Filament::setTenant($dungun);
    app(BranchContext::class)->setBranch($dungun);
    app(PermissionRegistrar::class)->setPermissionsTeamId($dungun->getKey());

    Livewire::test(ListEmployments::class)
        ->mountAction('addStaff')
        ->callAction(
            TestAction::make('createOption')->schemaComponent('department_id', 'mountedActionSchema0'),
            data: ['name_ms' => 'Pentadbiran', 'code' => 'ADM'],
        )
        ->callAction(
            TestAction::make('createOption')->schemaComponent('position_id', 'mountedActionSchema0'),
            data: ['name_ms' => 'Kerani', 'code' => 'CLK'],
        )
        ->fillForm([
            'full_name' => 'Staf Dungun Satu',
            'ic_no' => '940512-11-5331',
            'phone' => '019-4445566',
            'personal_email' => 'staf1.dungun@ppn.test',
            'employment_type_id' => $permanent->getKey(),
            'joined_at' => '2026-01-01',
            'current_basic_salary_rm' => '2200.00',
            'create_login_account' => true,
            'email' => 'staf1.dungun@ppn.test',
            'role_name' => SystemRole::Staff->value,
            'password' => 'StafDungun@2026!',
            'password_confirmation' => 'StafDungun@2026!',
        ])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    /** @var User $staffUser */
    $staffUser = User::query()
        ->withoutGlobalScopes()
        ->where('email', 'staf1.dungun@ppn.test')
        ->firstOrFail();

    // Staff user opens /admin/PPKDUNGUN/my-leaves/create and sees leave types
    $this->actingAs($staffUser);
    Filament::setTenant($dungun);
    app(BranchContext::class)->setBranch($dungun);
    app(PermissionRegistrar::class)->setPermissionsTeamId($dungun->getKey());

    /** @var LeaveType $annualLeave */
    $annualLeave = LeaveType::query()->where('code', 'AL')->firstOrFail();

    $this->get("/admin/{$dungun->code}/my-leaves/create")
        ->assertOk()
        ->assertSee('Cuti Tahunan');

    Livewire::test(CreateMyLeave::class)
        ->fillForm([
            'leave_type_id' => $annualLeave->getKey(),
            'start_date' => '2026-12-21',
            'end_date' => '2026-12-21',
            'is_half_day' => false,
            'reason' => 'Urusan keluarga',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    // Staff user opens /admin/PPKDUNGUN/my-claims/create and sees claim types
    /** @var ClaimType $mileageClaim */
    $mileageClaim = ClaimType::query()->where('code', 'MILEAGE')->firstOrFail();

    $this->get("/admin/{$dungun->code}/my-claims/create")
        ->assertOk()
        ->assertSee('Perjalanan / Mileage')
        ->assertSee('Lain-lain');

    Livewire::test(CreateMyClaim::class)
        ->fillForm([
            'title' => 'Tuntutan Perjalanan Dungun',
            'claim_month' => 12,
            'claim_year' => 2026,
            'pay_with_payroll' => true,
            'items' => [
                [
                    'claim_type_id' => $mileageClaim->getKey(),
                    'expense_date' => '2026-12-10',
                    'description' => 'Lawatan tapak ladang',
                    'distance_km' => 40,
                ],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    // Staff user opens /admin/PPKDUNGUN/apply-time-off and sees half-day leave types (not MC)
    $this->get("/admin/{$dungun->code}/apply-time-off")
        ->assertOk()
        ->assertSee('Cuti Tahunan')
        ->assertDontSee('Cuti Sakit');

    Livewire::test(ApplyTimeOff::class)
        ->fillForm([
            'leave_type_id' => $annualLeave->getKey(),
            'work_date' => '2026-12-22',
            'half_day_period' => 'morning',
            'reason' => 'Urusan bank pagi',
        ])
        ->call('submit')
        ->assertHasNoFormErrors();

    // Staff user opens /admin/PPKDUNGUN/my-overtimes/create and submits overtime
    $this->get("/admin/{$dungun->code}/my-overtimes/create")
        ->assertOk();

    Livewire::test(CreateMyOvertime::class)
        ->fillForm([
            'work_date' => '2026-12-14',
            'hours' => 2.0,
            'reason' => 'Kerja tutup akaun',
        ])
        ->call('create')
        ->assertHasNoFormErrors();
});

it('lets Super Admin, Admin PPN, and Admin PPK set office geofence location via popup map picker on branch edit', function (): void {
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

    Filament::setCurrentPanel(Filament::getPanel('admin'));

    // 1. Admin PPN sets PPN office location
    $this->actingAs($hrPpn);
    Filament::setTenant($ppn);
    app(BranchContext::class)->setBranch($ppn);
    app(PermissionRegistrar::class)->setPermissionsTeamId($ppn->getKey());

    $this->get("/admin/{$ppn->code}/branches/{$ppn->getKey()}/edit")
        ->assertOk()
        ->assertSee('Pilih Lokasi di Peta')
        ->assertSee('Tetapkan Lokasi Pejabat (Drop Pin)');

    Livewire::test(EditBranch::class, ['record' => $ppn->getKey()])
        ->fillForm([
            'latitude' => 5.319812,
            'longitude' => 103.132456,
            'geofence_radius_meters' => 250,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $ppn->refresh();
    expect((float) $ppn->latitude)->toBe(5.319812);
    expect((float) $ppn->longitude)->toBe(103.132456);
    expect($ppn->geofence_radius_meters)->toBe(250);

    // 2. Admin PPK sets own PPK office location, and cannot edit PPN
    session()->flush();
    $this->actingAs($besutAdmin);
    Filament::setTenant($besut);
    app(BranchContext::class)->setBranch($besut);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    $this->get("/admin/{$besut->code}/branches/{$ppn->getKey()}/edit")
        ->assertNotFound();

    $this->get("/admin/{$besut->code}/branches/{$besut->getKey()}/edit")
        ->assertOk()
        ->assertSee('Pilih Lokasi di Peta');

    Livewire::test(EditBranch::class, ['record' => $besut->getKey()])
        ->fillForm([
            'latitude' => 5.735100,
            'longitude' => 102.495100,
            'geofence_radius_meters' => 300,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $besut->refresh();
    expect((float) $besut->latitude)->toBe(5.7351);
    expect((float) $besut->longitude)->toBe(102.4951);
    expect($besut->geofence_radius_meters)->toBe(300);

    // 3. Super Admin can also edit any branch location
    session()->flush();
    $this->actingAs($superAdmin);
    Filament::setTenant($ppn);
    app(BranchContext::class)->setBranch($ppn);
    app(PermissionRegistrar::class)->setPermissionsTeamId($ppn->getKey());

    $this->get("/admin/{$ppn->code}/branches/{$besut->getKey()}/edit")
        ->assertOk()
        ->assertSee('Pilih Lokasi di Peta');

    Livewire::test(EditBranch::class, ['record' => $besut->getKey()])
        ->fillForm([
            'latitude' => 5.833000,
            'longitude' => 102.550000,
            'geofence_radius_meters' => 200,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $besut->refresh();
    expect((float) $besut->latitude)->toBe(5.833);
    expect((float) $besut->longitude)->toBe(102.55);
    expect($besut->geofence_radius_meters)->toBe(200);
});
