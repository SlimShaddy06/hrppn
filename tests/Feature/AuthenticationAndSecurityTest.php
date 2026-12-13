<?php

declare(strict_types=1);

use App\Models\Activity;
use App\Models\Branch;
use App\Models\User;
use Database\Seeders\BranchSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\SettingSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Auth;

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        RoleAndPermissionSeeder::class,
        UserSeeder::class,
        SettingSeeder::class,
    ]);
});

it('allows all roles including admin roles to access dashboard without 2FA when 2FA enforcement is disabled for demo', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPK-BST')->firstOrFail();
    /** @var Branch $ppnt */
    $ppnt = Branch::query()->where('code', 'PPNT')->firstOrFail();

    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppnt.test')->firstOrFail();
    /** @var User $hrPpn */
    $hrPpn = User::query()->where('email', 'hrppn@ppnt.test')->firstOrFail();
    /** @var User $superAdmin */
    $superAdmin = User::query()->where('email', 'superadmin@ppnt.test')->firstOrFail();

    $this->actingAs($besutAdmin)
        ->get("/admin/{$besut->code}")
        ->assertOk();

    $this->actingAs($hrPpn)
        ->get("/admin/{$ppnt->code}")
        ->assertOk();

    $this->actingAs($superAdmin)
        ->get("/admin/{$ppnt->code}")
        ->assertOk();
});

it('forces mandatory 2FA setup for super admin, hr ppn, and branch admin when 2FA enforcement is enabled', function (): void {
    config()->set('hrppn.security.enforce_2fa', true);

    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPK-BST')->firstOrFail();
    /** @var Branch $ppnt */
    $ppnt = Branch::query()->where('code', 'PPNT')->firstOrFail();

    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppnt.test')->firstOrFail();
    /** @var User $hrPpn */
    $hrPpn = User::query()->where('email', 'hrppn@ppnt.test')->firstOrFail();
    /** @var User $superAdmin */
    $superAdmin = User::query()->where('email', 'superadmin@ppnt.test')->firstOrFail();

    $this->actingAs($besutAdmin)
        ->get("/admin/{$besut->code}")
        ->assertRedirectToRoute('filament.admin.auth.multi-factor-authentication.set-up-required');

    $this->actingAs($hrPpn)
        ->get("/admin/{$ppnt->code}")
        ->assertRedirectToRoute('filament.admin.auth.multi-factor-authentication.set-up-required');

    $this->actingAs($superAdmin)
        ->get("/admin/{$ppnt->code}")
        ->assertRedirectToRoute('filament.admin.auth.multi-factor-authentication.set-up-required');

    // Once 2FA is enabled, dashboard access succeeds
    $besutAdmin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    $this->actingAs($besutAdmin)
        ->get("/admin/{$besut->code}")
        ->assertOk();
});

it('allows non-mandatory roles to access dashboard without 2FA', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPK-BST')->firstOrFail();
    /** @var User $payrollOfficer */
    $payrollOfficer = User::query()->where('email', 'payroll.bst@ppnt.test')->firstOrFail();

    $this->actingAs($payrollOfficer)
        ->get("/admin/{$besut->code}")
        ->assertOk();
});

it('prevents inactive users from accessing the admin panel', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPK-BST')->firstOrFail();
    /** @var User $payrollOfficer */
    $payrollOfficer = User::query()->where('email', 'payroll.bst@ppnt.test')->firstOrFail();
    $payrollOfficer->update(['is_active' => false]);

    $this->actingAs($payrollOfficer)
        ->get("/admin/{$besut->code}")
        ->assertForbidden();
});

it('automatically logs out inactive sessions and records audit event', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPK-BST')->firstOrFail();
    /** @var User $payrollOfficer */
    $payrollOfficer = User::query()->where('email', 'payroll.bst@ppnt.test')->firstOrFail();

    $expiredTimestamp = now()->subMinutes(45)->timestamp;

    $this->actingAs($payrollOfficer)
        ->withSession(['hrppn_last_activity_ts' => $expiredTimestamp])
        ->get("/admin/{$besut->code}")
        ->assertRedirect('/admin/login');

    expect(Auth::check())->toBeFalse();
    expect(
        Activity::query()
            ->withoutGlobalScope('branch')
            ->where('log_name', 'auth')
            ->where('description', 'session_expired')
            ->where('causer_id', $payrollOfficer->getKey())
            ->exists()
    )->toBeTrue();
});
