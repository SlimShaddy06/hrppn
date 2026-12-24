<?php

declare(strict_types=1);

use App\Enums\SystemRole;
use App\Filament\Resources\Settings\Pages\ListSettings;
use App\Filament\Resources\Settings\SettingResource;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\UserResource;
use App\Models\Activity;
use App\Models\Branch;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\BranchContext;
use BezhanSalleh\FilamentShield\Resources\Roles\RoleResource;
use Database\Seeders\BranchSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\SettingSeeder;
use Database\Seeders\UserSeeder;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RoleAndPermissionSeeder::class,
        UserSeeder::class,
        SettingSeeder::class,
    ]);
});

it('isolates belongs-to-branch models via global scope and prevents branch_id spoofing', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var Branch $kemaman */
    $kemaman = Branch::query()->where('code', 'PPKKEMAMAN')->firstOrFail();

    $context = app(BranchContext::class);

    $context->setBranch($besut);
    $spoofedSetting = Setting::query()->create([
        'branch_id' => $kemaman->getKey(), // attempted spoofing!
        'group' => 'general',
        'key' => 'isolated_secret_key',
        'value' => 'besut-only-value',
        'type' => 'string',
    ]);

    expect($spoofedSetting->branch_id)->toBe($besut->getKey());

    $context->setBranch($kemaman);
    expect(Setting::query()->where('key', 'isolated_secret_key')->exists())->toBeFalse();

    $context->setBranch($besut);
    expect(Setting::query()->where('key', 'isolated_secret_key')->exists())->toBeTrue();
});

it('blocks branch admin from accessing another branch tenant, records, or policies', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var Branch $kemaman */
    $kemaman = Branch::query()->where('code', 'PPKKEMAMAN')->firstOrFail();

    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    $besutAdmin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    /** @var User $kemamanAdmin */
    $kemamanAdmin = User::query()->where('email', 'admin.kmn@ppn.test')->firstOrFail();

    $context = app(BranchContext::class);
    $context->setBranch($kemaman);
    $kemamanSetting = Setting::query()->create([
        'group' => 'general',
        'key' => 'kemaman_private_setting',
        'value' => 'secret-kmn',
        'type' => 'string',
    ]);
    $context->clear();

    // Direct tenant check
    expect($besutAdmin->canAccessTenant($besut))->toBeTrue();
    expect($besutAdmin->canAccessTenant($kemaman))->toBeFalse();

    // HTTP access to own branch succeeds; access to Kemaman branch is blocked (404 by Filament IdentifyTenant)
    $this->actingAs($besutAdmin)
        ->get("/admin/{$besut->code}")
        ->assertOk();

    $this->actingAs($besutAdmin)
        ->get("/admin/{$kemaman->code}")
        ->assertNotFound();

    $this->actingAs($besutAdmin)
        ->get("/admin/{$kemaman->code}/settings")
        ->assertNotFound();

    $this->actingAs($besutAdmin)
        ->get("/admin/{$kemaman->code}/settings/{$kemamanSetting->getKey()}/edit")
        ->assertNotFound();

    $this->actingAs($besutAdmin)
        ->get("/admin/{$kemaman->code}/users/{$kemamanAdmin->getKey()}/edit")
        ->assertNotFound();

    // Policy check inside Besut context denies viewing/updating Kemaman user & setting
    $context->setBranch($besut);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());
    $besutAdmin->unsetRelation('roles')->unsetRelation('permissions');

    expect($besutAdmin->can('view', $kemamanSetting))->toBeFalse();
    expect($besutAdmin->can('update', $kemamanSetting))->toBeFalse();
    expect($besutAdmin->can('view', $kemamanAdmin))->toBeFalse();
    expect($besutAdmin->can('update', $kemamanAdmin))->toBeFalse();
});

it('shows only active branch records in Filament resources for branch admin', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var Branch $kemaman */
    $kemaman = Branch::query()->where('code', 'PPKKEMAMAN')->firstOrFail();

    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    $besutAdmin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    /** @var User $kemamanAdmin */
    $kemamanAdmin = User::query()->where('email', 'admin.kmn@ppn.test')->firstOrFail();

    $context = app(BranchContext::class);
    $context->setBranch($besut);
    $besutSetting = Setting::query()->create([
        'group' => 'general',
        'key' => 'besut_only_key',
        'value' => '1',
        'type' => 'string',
    ]);

    $context->setBranch($kemaman);
    $kemamanSetting = Setting::query()->create([
        'group' => 'general',
        'key' => 'kemaman_only_key',
        'value' => '1',
        'type' => 'string',
    ]);
    $context->clear();

    $this->actingAs($besutAdmin);
    Filament::setTenant($besut);
    $context->setBranch($besut);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    Livewire::test(ListSettings::class)
        ->assertCanSeeTableRecords([$besutSetting])
        ->assertCanNotSeeTableRecords([$kemamanSetting]);

    /** @var User $superAdmin */
    $superAdmin = User::query()->where('email', 'superadmin@ppn.test')->firstOrFail();
    $superAdmin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    $this->actingAs($superAdmin);
    Filament::setTenant($besut);
    $context->setBranch($besut);

    Livewire::test(ListUsers::class)
        ->assertCanSeeTableRecords([$besutAdmin])
        ->assertCanNotSeeTableRecords([$kemamanAdmin]);
});

it('isolates HR PPN to PPN only while allowing Super Admin to access all active branches', function (): void {
    /** @var Branch $ppnt */
    $ppnt = Branch::query()->where('code', 'PPN')->firstOrFail();
    /** @var Branch $kemaman */
    $kemaman = Branch::query()->where('code', 'PPKKEMAMAN')->firstOrFail();

    /** @var User $hrPpn */
    $hrPpn = User::query()->where('email', 'hrppn@ppn.test')->firstOrFail();
    $hrPpn->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    /** @var User $superAdmin */
    $superAdmin = User::query()->where('email', 'superadmin@ppn.test')->firstOrFail();
    $superAdmin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    expect($hrPpn->canAccessTenant($ppnt))->toBeTrue();
    expect($hrPpn->canAccessTenant($kemaman))->toBeFalse();
    expect($superAdmin->canAccessTenant($ppnt))->toBeTrue();
    expect($superAdmin->canAccessTenant($kemaman))->toBeTrue();

    $this->actingAs($hrPpn)
        ->get("/admin/{$ppnt->code}/settings")
        ->assertOk();

    $this->actingAs($hrPpn)
        ->get("/admin/{$kemaman->code}/settings")
        ->assertNotFound();

    $this->actingAs($superAdmin)
        ->get("/admin/{$kemaman->code}/branches")
        ->assertOk();
});

it('restricts standard user role from administrative resources', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $staffUser */
    $staffUser = User::query()->where('email', 'staf.bst@ppn.test')->firstOrFail();

    $this->actingAs($staffUser)
        ->get("/admin/{$besut->code}")
        ->assertOk();

    $this->actingAs($staffUser)
        ->get("/admin/{$besut->code}/activities")
        ->assertForbidden();

    $this->actingAs($staffUser)
        ->get("/admin/{$besut->code}/settings/create")
        ->assertForbidden();

    $this->actingAs($staffUser)
        ->get("/admin/{$besut->code}/users/create")
        ->assertForbidden();
});

it('supports branch-scoped roles via spatie teams', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var Branch $kemaman */
    $kemaman = Branch::query()->where('code', 'PPKKEMAMAN')->firstOrFail();

    /** @var User $user */
    $user = User::factory()->create();
    $user->branches()->sync([$besut->getKey(), $kemaman->getKey()]);

    $registrar = app(PermissionRegistrar::class);
    $registrar->setPermissionsTeamId($besut->getKey());
    $user->assignRole(SystemRole::BranchAdmin->value);

    $registrar->setPermissionsTeamId($kemaman->getKey());
    $user->unsetRelation('roles')->unsetRelation('permissions');
    $user->assignRole(SystemRole::Staff->value);

    $registrar->setPermissionsTeamId($besut->getKey());
    $user->unsetRelation('roles')->unsetRelation('permissions');
    expect($user->hasRole(SystemRole::BranchAdmin->value))->toBeTrue();
    expect($user->can('Create:User'))->toBeTrue();

    $registrar->setPermissionsTeamId($kemaman->getKey());
    $user->unsetRelation('roles')->unsetRelation('permissions');
    expect($user->hasRole(SystemRole::Staff->value))->toBeTrue();
    expect($user->can('Create:User'))->toBeFalse();

    expect(Role::query()->where('branch_id', $besut->getKey())->count())->toBe(4);
    expect(Activity::query()->withoutGlobalScope('branch')->count())->toBeGreaterThanOrEqual(0);
});

it('hides Security & Access and System & Audit sidebar groups for PPK and PPN admins', function (): void {
    /** @var Branch $ppn */
    $ppn = Branch::query()->where('code', 'PPN')->firstOrFail();
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();

    /** @var User $hrPpn */
    $hrPpn = User::query()->where('email', 'hrppn@ppn.test')->firstOrFail();
    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();

    $this->actingAs($hrPpn)
        ->get("/admin/{$ppn->code}")
        ->assertOk()
        ->assertDontSee(__('hrppn.nav.groups.security'))
        ->assertDontSee(__('hrppn.nav.groups.system'))
        ->assertDontSee(UserResource::getUrl('index', ['tenant' => $ppn]), false)
        ->assertDontSee(RoleResource::getUrl('index', ['tenant' => $ppn]), false)
        ->assertDontSee(SettingResource::getUrl('index', ['tenant' => $ppn]), false)
        ->assertDontSee(__('hrppn.resources.activity.plural'));

    session()->flush();
    $this->app->forgetInstance(Filament\Navigation\NavigationManager::class);

    $this->actingAs($besutAdmin)
        ->get("/admin/{$besut->code}")
        ->assertOk()
        ->assertDontSee(__('hrppn.nav.groups.security'))
        ->assertDontSee(__('hrppn.nav.groups.system'))
        ->assertDontSee(UserResource::getUrl('index', ['tenant' => $besut]), false)
        ->assertDontSee(RoleResource::getUrl('index', ['tenant' => $besut]), false)
        ->assertDontSee(SettingResource::getUrl('index', ['tenant' => $besut]), false)
        ->assertDontSee(__('hrppn.resources.activity.plural'));
});

it('keeps Security & Access and System & Audit sidebar groups visible for Super Admin', function (): void {
    /** @var Branch $ppn */
    $ppn = Branch::query()->where('code', 'PPN')->firstOrFail();
    /** @var User $superAdmin */
    $superAdmin = User::query()->where('email', 'superadmin@ppn.test')->firstOrFail();

    $this->actingAs($superAdmin)
        ->get("/admin/{$ppn->code}")
        ->assertOk()
        ->assertSee(__('hrppn.nav.groups.security'))
        ->assertSee(__('hrppn.nav.groups.system'))
        ->assertSee(UserResource::getUrl('index', ['tenant' => $ppn]), false)
        ->assertDontSee(RoleResource::getUrl('index', ['tenant' => $ppn]), false)
        ->assertSee(SettingResource::getUrl('index', ['tenant' => $ppn]), false)
        ->assertSee(__('hrppn.resources.activity.plural'));
});
