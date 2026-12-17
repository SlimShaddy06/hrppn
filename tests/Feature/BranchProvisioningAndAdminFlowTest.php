<?php

declare(strict_types=1);

use App\Enums\BranchType;
use App\Enums\SystemRole;
use App\Filament\Pages\Auth\Login;
use App\Filament\Resources\Branches\Pages\CreateBranch;
use App\Filament\Resources\Employments\Pages\CreateEmployment;
use App\Filament\Resources\Employments\Pages\EditEmployment;
use App\Filament\Resources\Employments\Pages\ListEmployments;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employment;
use App\Models\EmploymentType;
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
