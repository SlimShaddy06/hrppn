<?php

declare(strict_types=1);

use App\Enums\SystemRole;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\Branch;
use App\Models\Employee;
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
use Illuminate\Support\Facades\DB;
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

it('renders user creation and edit pages without running distinct queries on branches', function (): void {
    /** @var Branch $ppn */
    $ppn = Branch::query()->where('code', 'PPN')->firstOrFail();

    /** @var User $superAdmin */
    $superAdmin = User::query()->where('email', 'superadmin@ppn.test')->firstOrFail();
    $superAdmin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    /** @var User $ppnStaffUser */
    $ppnStaffUser = User::query()->create([
        'name' => 'Staf PPN Biasa',
        'email' => 'staf.biasa.ppn@ppn.test',
        'password' => bcrypt('Hrppn@2026!Secure'),
        'locale' => 'ms',
        'is_active' => true,
    ]);
    $ppnStaffUser->branches()->sync([$ppn->getKey() => ['is_default' => true]]);
    app(PermissionRegistrar::class)->setPermissionsTeamId($ppn->getKey());
    $ppnStaffUser->syncRoles([SystemRole::Staff->value]);

    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    $this->actingAs($superAdmin)
        ->get("/admin/{$ppn->code}/users")
        ->assertOk()
        ->assertSee('superadmin@ppn.test')
        ->assertSee('hrppn@ppn.test')
        ->assertDontSee('staf.biasa.ppn@ppn.test');

    $this->actingAs($superAdmin)
        ->get("/admin/{$ppn->code}/users/create")
        ->assertOk();

    $this->actingAs($superAdmin)
        ->get("/admin/{$ppn->code}/users/{$superAdmin->getKey()}/edit")
        ->assertOk();

    $badQueries = array_filter(
        $queries,
        fn (string $sql): bool => stripos($sql, 'distinct') !== false && stripos($sql, 'branches') !== false,
    );

    expect($badQueries)->toBeEmpty();
});

it('allows super admin to create and edit users with multiple branches, roles, and linked employee', function (): void {
    /** @var Branch $ppn */
    $ppn = Branch::query()->where('code', 'PPN')->firstOrFail();
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var EmploymentType $permanent */
    $permanent = EmploymentType::query()->firstOrFail();

    /** @var User $superAdmin */
    $superAdmin = User::query()->where('email', 'superadmin@ppn.test')->firstOrFail();
    $superAdmin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    $employee = Employee::query()->create([
        'full_name' => 'Ahmad Staf Baru',
    ]);

    $context = app(BranchContext::class);
    $context->setBranch($ppn);

    Employment::query()->create([
        'employee_id' => $employee->getKey(),
        'branch_id' => $ppn->getKey(),
        'staff_no' => 'PPN-9999',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2026-01-01',
        'current_basic_salary_sen' => 300000,
    ]);

    $this->actingAs($superAdmin);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($ppn);
    app(PermissionRegistrar::class)->setPermissionsTeamId($ppn->getKey());

    Livewire::test(CreateUser::class)
        ->fillForm([
            'name' => 'Pengguna Baharu',
            'email' => 'pengguna.baharu@ppn.test',
            'password' => 'Hrppn@2026!Secure',
            'locale' => 'ms',
            'is_active' => true,
            'role_name' => SystemRole::HrPpn->value,
            'branches' => [(string) $ppn->getKey(), (string) $besut->getKey()],
            'employee_id' => $employee->getKey(),
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    /** @var User $created */
    $created = User::query()->where('email', 'pengguna.baharu@ppn.test')->firstOrFail();
    expect($created->branches()->pluck('branches.id')->all())
        ->toEqualCanonicalizing([$ppn->getKey(), $besut->getKey()]);
    expect($employee->fresh()?->user_id)->toBe($created->getKey());

    app(PermissionRegistrar::class)->setPermissionsTeamId($ppn->getKey());
    $created->unsetRelation('roles')->unsetRelation('permissions');
    expect($created->hasRole(SystemRole::HrPpn->value))->toBeTrue();

    Livewire::test(EditUser::class, ['record' => $created->getRouteKey()])
        ->assertFormSet([
            'name' => 'Pengguna Baharu',
            'branches' => [(string) $ppn->getKey(), (string) $besut->getKey()],
            'role_name' => SystemRole::HrPpn->value,
            'employee_id' => $employee->getKey(),
        ])
        ->fillForm([
            'branches' => [(string) $besut->getKey()],
            'role_name' => SystemRole::Staff->value,
            'employee_id' => null,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($created->branches()->pluck('branches.id')->all())->toBe([$besut->getKey()]);
    expect($employee->fresh()?->user_id)->toBeNull();

    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());
    $created->unsetRelation('roles')->unsetRelation('permissions');
    expect($created->hasRole(SystemRole::Staff->value))->toBeTrue();
});
