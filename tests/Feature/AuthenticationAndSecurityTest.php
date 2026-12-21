<?php

declare(strict_types=1);

use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\OnlineUsers;
use App\Models\Activity;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\User;
use Database\Seeders\BranchSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\SettingSeeder;
use Database\Seeders\UserSeeder;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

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
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var Branch $ppnt */
    $ppnt = Branch::query()->where('code', 'PPN')->firstOrFail();

    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    /** @var User $hrPpn */
    $hrPpn = User::query()->where('email', 'hrppn@ppn.test')->firstOrFail();
    /** @var User $superAdmin */
    $superAdmin = User::query()->where('email', 'superadmin@ppn.test')->firstOrFail();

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
    if (! Filament::getPanel('admin')->hasMultiFactorAuthentication()) {
        $this->markTestSkipped('2FA is temporarily disabled.');
    }

    config()->set('hrppn.security.enforce_2fa', true);

    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var Branch $ppnt */
    $ppnt = Branch::query()->where('code', 'PPN')->firstOrFail();

    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    /** @var User $hrPpn */
    $hrPpn = User::query()->where('email', 'hrppn@ppn.test')->firstOrFail();
    /** @var User $superAdmin */
    $superAdmin = User::query()->where('email', 'superadmin@ppn.test')->firstOrFail();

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

it('does not prompt for 2FA during login when 2FA is temporarily disabled even if user has a secret', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    $besutAdmin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    Filament::setCurrentPanel(Filament::getPanel('admin'));

    Livewire::test(Login::class)
        ->fillForm([
            'email' => 'admin.bst@ppn.test',
            'password' => 'Hrppn@2026!',
        ])
        ->call('authenticate')
        ->assertHasNoFormErrors()
        ->assertRedirect("/admin/{$besut->code}");

    expect(Auth::id())->toBe($besutAdmin->getKey());
});

it('allows non-mandatory roles to access dashboard without 2FA', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $staffUser */
    $staffUser = User::query()->where('email', 'staf.bst@ppn.test')->firstOrFail();

    $this->actingAs($staffUser)
        ->get("/admin/{$besut->code}")
        ->assertOk();
});

it('prevents inactive users from accessing the admin panel', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $staffUser */
    $staffUser = User::query()->where('email', 'staf.bst@ppn.test')->firstOrFail();
    $staffUser->update(['is_active' => false]);

    $this->actingAs($staffUser)
        ->get("/admin/{$besut->code}")
        ->assertForbidden();
});

it('automatically logs out inactive sessions and records audit event', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $staffUser */
    $staffUser = User::query()->where('email', 'staf.bst@ppn.test')->firstOrFail();

    $expiredTimestamp = now()->subMinutes(45)->timestamp;

    $this->actingAs($staffUser)
        ->withSession(['hrppn_last_activity_ts' => $expiredTimestamp])
        ->get("/admin/{$besut->code}")
        ->assertRedirect('/admin/login');

    expect(Auth::check())->toBeFalse();
    expect(
        Activity::query()
            ->withoutGlobalScope('branch')
            ->where('log_name', 'auth')
            ->where('description', 'session_expired')
            ->where('causer_id', $staffUser->getKey())
            ->exists()
    )->toBeTrue();
});

it('uses one shared login page and redirects each user to their own branch even if intended URL belonged to another branch', function (): void {
    /** @var Branch $ppn */
    $ppn = Branch::query()->where('code', 'PPN')->firstOrFail();
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();

    $this->get('/')->assertRedirect('/admin');
    $this->get('/admin')->assertRedirect('/admin/login');

    // Simulate guest attempting a PPN URL before signing in as a PPK Besut admin
    session()->put('url.intended', url("/admin/{$ppn->code}/employments/1"));

    Filament::setCurrentPanel(Filament::getPanel('admin'));

    Livewire::test(Login::class)
        ->fillForm([
            'email' => 'admin.bst@ppn.test',
            'password' => 'Hrppn@2026!',
        ])
        ->call('authenticate')
        ->assertHasNoFormErrors()
        ->assertRedirect("/admin/{$besut->code}");

    expect(session()->has('url.intended'))->toBeFalse();
});

it('renders modern account profile page and allows updating profile, locale, and password', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $staffUser */
    $staffUser = User::query()->where('email', 'staf.bst@ppn.test')->firstOrFail();

    $this->actingAs($staffUser);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($besut);

    $this->get(route('filament.admin.auth.profile'))
        ->assertOk()
        ->assertSee(__('hrppn.account_profile.summary_section'))
        ->assertSee(__('hrppn.account_profile.password_section'));

    Livewire::test(EditProfile::class)
        ->fillForm([
            'name' => 'Ahmad Firdaus Updated',
            'locale' => 'en',
            'password' => 'NewSecret@2026!',
            'passwordConfirmation' => 'NewSecret@2026!',
            'currentPassword' => 'Hrppn@2026!',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $staffUser->refresh();
    expect($staffUser->name)->toBe('Ahmad Firdaus Updated');
    expect($staffUser->locale)->toBe('en');
    expect(Hash::check('NewSecret@2026!', $staffUser->password))->toBeTrue();
});

it('allows staff to sign in using either NRIC number (with or without dashes) or email address', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $staffUser */
    $staffUser = User::query()->where('email', 'staf.bst@ppn.test')->firstOrFail();

    Employee::query()->create([
        'branch_id' => $besut->getKey(),
        'user_id' => $staffUser->getKey(),
        'full_name' => 'Staf Login IC',
        'ic_no' => '940512-11-5321',
    ]);

    Filament::setCurrentPanel(Filament::getPanel('admin'));

    // 1. Formatted IC number
    Livewire::test(Login::class)
        ->fillForm([
            'email' => '940512-11-5321',
            'password' => 'Hrppn@2026!',
        ])
        ->call('authenticate')
        ->assertHasNoFormErrors()
        ->assertRedirect("/admin/{$besut->code}");

    expect(Auth::id())->toBe($staffUser->getKey());

    Auth::logout();
    session()->invalidate();
    session()->regenerateToken();

    // 2. Unformatted IC digits (no dashes)
    Livewire::test(Login::class)
        ->fillForm([
            'email' => '940512115321',
            'password' => 'Hrppn@2026!',
        ])
        ->call('authenticate')
        ->assertHasNoFormErrors()
        ->assertRedirect("/admin/{$besut->code}");

    expect(Auth::id())->toBe($staffUser->getKey());

    Auth::logout();
    session()->invalidate();
    session()->regenerateToken();

    // 3. Standard email (case-insensitive)
    Livewire::test(Login::class)
        ->fillForm([
            'email' => 'STAF.BST@PPN.TEST',
            'password' => 'Hrppn@2026!',
        ])
        ->call('authenticate')
        ->assertHasNoFormErrors()
        ->assertRedirect("/admin/{$besut->code}");

    expect(Auth::id())->toBe($staffUser->getKey());

    Auth::logout();
    session()->invalidate();
    session()->regenerateToken();

    // 4. Unknown IC rejected cleanly
    Livewire::test(Login::class)
        ->fillForm([
            'email' => '000101-11-9999',
            'password' => 'Hrppn@2026!',
        ])
        ->call('authenticate')
        ->assertHasFormErrors(['email']);

    expect(Auth::check())->toBeFalse();
});

it('allows only super admin to view the online users log and shows active logged-in users', function (): void {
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

    $hrPpn->forceFill([
        'last_login_at' => now()->subMinutes(4),
        'last_activity_at' => now()->subMinutes(1),
    ])->saveQuietly();

    $besutAdmin->forceFill([
        'last_login_at' => now()->subHours(3),
        'last_activity_at' => now()->subHours(2),
    ])->saveQuietly();

    // Non-superadmin cannot access OnlineUsers page
    $this->actingAs($hrPpn)
        ->get("/admin/{$ppn->code}/online-users")
        ->assertForbidden();

    // SuperAdmin can access OnlineUsers page and sees active users across branches
    $this->actingAs($superAdmin);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($ppn);

    $this->get("/admin/{$ppn->code}/online-users")
        ->assertOk()
        ->assertSee($hrPpn->name)
        ->assertSee($hrPpn->email)
        ->assertDontSee($besutAdmin->email);

    // Logging out clears last_activity_at so user is removed from online list and logged in auth events
    $this->actingAs($hrPpn);
    Auth::logout();
    expect($hrPpn->fresh()?->last_activity_at)->toBeNull();

    $this->actingAs($superAdmin);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($ppn);

    $this->get("/admin/{$ppn->code}/online-users")
        ->assertOk()
        ->assertSee(__('hrppn.online_users.events.user_logged_out'));

    $onlineIds = collect(Livewire::test(OnlineUsers::class)->viewData('rows') ?? [])
        ->pluck('id')
        ->all();

    expect($onlineIds)->not->toContain($hrPpn->getKey());
    expect($onlineIds)->toContain($superAdmin->getKey());
});
