<?php

declare(strict_types=1);

use App\Enums\BranchType;
use App\Enums\SystemRole;
use App\Filament\Pages\Auth\Login;
use App\Filament\Resources\Branches\Pages\CreateBranch;
use App\Filament\Resources\Employments\Pages\CreateEmployment;
use App\Filament\Resources\Employments\Pages\EditEmployment;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Models\Branch;
use App\Models\Employment;
use App\Models\EmploymentType;
use App\Models\User;
use App\Support\BranchContext;
use Database\Seeders\BranchSeeder;
use Database\Seeders\EmploymentTypeSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\SettingSeeder;
use Database\Seeders\UserSeeder;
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
