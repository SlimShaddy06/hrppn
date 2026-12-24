<?php

declare(strict_types=1);

use App\Actions\Employee\SyncStaffUserAccountAction;
use App\Enums\SystemRole;
use App\Filament\Pages\MyAttendance;
use App\Filament\Pages\MyProfile;
use App\Filament\Resources\Employments\Pages\EditEmployment;
use App\Filament\Resources\Employments\Pages\ListEmployments;
use App\Filament\Resources\Employments\Pages\ViewEmployment;
use App\Filament\Resources\MyClaims\MyClaimResource;
use App\Filament\Resources\MyPayslips\MyPayslipResource;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employment;
use App\Models\EmploymentType;
use App\Models\Position;
use App\Models\User;
use App\Support\BranchContext;
use App\Support\MalaysianIcParser;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed();
});

it('displays 14 vertical staff menu sections with personal detail as default on staff view and edit pages', function (): void {
    /** @var Branch $ppn */
    $ppn = Branch::query()->where('code', 'PPN')->firstOrFail();
    /** @var User $hrPpn */
    $hrPpn = User::query()->where('email', 'hrppn@ppn.test')->firstOrFail();
    $hrPpn->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    /** @var Employment $employment */
    $employment = Employment::query()
        ->withoutGlobalScope('branch')
        ->where('branch_id', $ppn->getKey())
        ->orderBy('id')
        ->firstOrFail();

    $this->actingAs($hrPpn);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($ppn);
    app(BranchContext::class)->setBranch($ppn);
    app(PermissionRegistrar::class)->setPermissionsTeamId($ppn->getKey());

    Livewire::test(ViewEmployment::class, ['record' => $employment->getRouteKey()])
        ->assertOk()
        ->assertSet('activeSection', 'personal')
        ->assertSee($employment->employee->full_name)
        ->assertSee(__('hrppn.resources.employment.tabs.personal'))
        ->assertSee(__('hrppn.resources.employment.tabs.employment'))
        ->assertSee(__('hrppn.resources.employment.tabs.family_detail'))
        ->assertSee(__('hrppn.resources.employment.tabs.training_certificate'))
        ->assertSee(__('hrppn.resources.employment.tabs.equipment'))
        ->assertSee(__('hrppn.resources.employment.tabs.disciplinary'))
        ->assertSee(__('hrppn.resources.employment.tabs.app_setting'));

    Livewire::test(EditEmployment::class, ['record' => $employment->getRouteKey()])
        ->assertOk()
        ->assertSet('activeSection', 'personal')
        ->assertSee($employment->employee->full_name)
        ->assertSee(__('hrppn.resources.employment.sections.personal'))
        ->assertSee(__('hrppn.resources.employment.sections.login_account'));
});

it('allows HR to create and link a staff login account from employment page unlocking payslips, claims, and attendance', function (): void {
    /** @var Branch $ppn */
    $ppn = Branch::query()->where('code', 'PPN')->firstOrFail();
    /** @var User $hrPpn */
    $hrPpn = User::query()->where('email', 'hrppn@ppn.test')->firstOrFail();
    $hrPpn->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    /** @var Employment $employment */
    $employment = Employment::query()
        ->withoutGlobalScope('branch')
        ->where('branch_id', $ppn->getKey())
        ->whereHas('employee', fn ($q) => $q->whereNull('user_id'))
        ->orderBy('id')
        ->firstOrFail();

    $this->actingAs($hrPpn);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($ppn);
    app(BranchContext::class)->setBranch($ppn);
    app(PermissionRegistrar::class)->setPermissionsTeamId($ppn->getKey());

    $loginEmail = 'ahmad.staf@ppn.test';

    Livewire::test(EditEmployment::class, ['record' => $employment->getRouteKey()])
        ->callAction('manageStaffLogin', data: [
            'mode' => 'create',
            'name' => $employment->employee->full_name,
            'email' => $loginEmail,
            'password' => 'StafPpn@2026!',
            'is_active' => true,
        ])
        ->assertHasNoActionErrors();

    $employment->refresh();
    $employee = $employment->employee->fresh();
    expect($employee?->user_id)->not->toBeNull();

    /** @var User $staffUser */
    $staffUser = User::query()->where('email', $loginEmail)->firstOrFail();
    expect($staffUser->branches()->whereKey($ppn->getKey())->exists())->toBeTrue();

    // Non-SuperAdmin cannot escalate a staff account to SuperAdmin
    $sanitized = app(SyncStaffUserAccountAction::class)->execute($employment, [
        'mode' => 'create',
        'name' => $staffUser->name,
        'email' => $loginEmail,
        'role_name' => SystemRole::SuperAdmin->value,
        'is_active' => true,
    ], $hrPpn);
    expect($sanitized->isSuperAdmin())->toBeFalse();

    // Newly created staff user can access self-service portal modules
    $this->actingAs($staffUser);
    Filament::setTenant($ppn);
    app(BranchContext::class)->setBranch($ppn);
    app(PermissionRegistrar::class)->setPermissionsTeamId($ppn->getKey());

    $this->get(MyPayslipResource::getUrl('index', ['tenant' => $ppn]))->assertOk();
    $this->get(MyClaimResource::getUrl('index', ['tenant' => $ppn]))->assertOk();
    $this->get(MyAttendance::getUrl(['tenant' => $ppn]))->assertOk();
    $this->get(MyProfile::getUrl(['tenant' => $ppn]))->assertOk();
});

it('auto-populates staff profile personal_email and displays NRIC when PPK/PPN admin creates login info', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    $besutAdmin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    /** @var Employment $employment */
    $employment = Employment::query()
        ->withoutGlobalScope('branch')
        ->where('branch_id', $besut->getKey())
        ->whereHas('employee', fn ($q) => $q->whereNull('user_id'))
        ->orderBy('id')
        ->firstOrFail();

    $profileEmail = 'profil.auto@ppn.test';
    $employment->employee->update(['personal_email' => $profileEmail]);

    $this->actingAs($besutAdmin);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($besut);
    app(BranchContext::class)->setBranch($besut);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    // Pre-filled email from profile & IC shown in modal + blank email falls back to personal_email cleanly
    Livewire::test(EditEmployment::class, ['record' => $employment->getRouteKey()])
        ->mountAction('manageStaffLogin')
        ->assertActionDataSet([
            'email' => $profileEmail,
            'ic_no_display' => MalaysianIcParser::normalize((string) $employment->employee->ic_no),
        ])
        ->setActionData([
            'mode' => 'create',
            'name' => $employment->employee->full_name,
            'email' => $profileEmail,
            'password' => 'StafAuto@2026!',
            'is_active' => true,
        ])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    $createdUser = User::query()->where('email', $profileEmail)->first();
    expect($createdUser)->not->toBeNull();
    expect($employment->employee->fresh()?->user_id)->toBe($createdUser?->getKey());
});

it('allows super admin to reset an existing linked staff user password from ViewEmployment without mode key error', function (): void {
    /** @var Branch $ppn */
    $ppn = Branch::query()->where('code', 'PPN')->firstOrFail();
    /** @var User $superAdmin */
    $superAdmin = User::query()->where('email', 'superadmin@ppn.test')->firstOrFail();

    /** @var Employment $employment */
    $employment = Employment::query()
        ->withoutGlobalScope('branch')
        ->where('branch_id', $ppn->getKey())
        ->orderBy('id')
        ->firstOrFail();

    $linkedUser = User::query()->create([
        'name' => $employment->employee->full_name,
        'email' => 'linked.staff.reset@ppn.test',
        'password' => 'OldPass@2026!',
        'locale' => 'ms',
        'is_active' => true,
    ]);
    $linkedUser->branches()->sync([$ppn->getKey() => ['is_default' => true]]);
    $employment->employee->update(['user_id' => $linkedUser->getKey()]);
    $employment->refresh();

    $this->actingAs($superAdmin);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($ppn);
    app(BranchContext::class)->setBranch($ppn);
    app(PermissionRegistrar::class)->setPermissionsTeamId($ppn->getKey());

    Livewire::test(ViewEmployment::class, ['record' => $employment->getRouteKey()])
        ->set('activeSection', 'app_setting')
        ->mountAction('manageStaffLogin')
        ->setActionData([
            'password' => 'NewReset@2026!',
        ])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect(Hash::check('NewReset@2026!', $linkedUser->fresh()->password))->toBeTrue();
});

it('resizes, center-crops to square, and compresses oversized staff photos automatically', function (): void {
    Storage::fake('public');

    /** @var Branch $ppn */
    $ppn = Branch::query()->where('code', 'PPN')->firstOrFail();
    /** @var User $hrPpn */
    $hrPpn = User::query()->where('email', 'hrppn@ppn.test')->firstOrFail();
    $hrPpn->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    /** @var Employment $employment */
    $employment = Employment::query()
        ->withoutGlobalScope('branch')
        ->where('branch_id', $ppn->getKey())
        ->orderBy('id')
        ->firstOrFail();

    $this->actingAs($hrPpn);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($ppn);
    app(BranchContext::class)->setBranch($ppn);
    app(PermissionRegistrar::class)->setPermissionsTeamId($ppn->getKey());

    $largePhoto = UploadedFile::fake()->image('big-portrait.png', 1800, 1200);

    Livewire::test(EditEmployment::class, ['record' => $employment->getRouteKey()])
        ->fillForm([
            'employee_data.photo_path' => $largePhoto,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $savedPath = (string) $employment->employee->fresh()?->photo_path;
    expect($savedPath)->toStartWith('employee-photos/')->toEndWith('.jpg');
    Storage::disk('public')->assertExists($savedPath);

    $storedBytes = Storage::disk('public')->get($savedPath);
    expect(is_string($storedBytes))->toBeTrue();

    $dimensions = getimagesizefromstring((string) $storedBytes);
    expect($dimensions)->toBeArray();
    expect($dimensions[0])->toBe(600);
    expect($dimensions[1])->toBe(600);

    // Simulate ephemeral container wipe (e.g. Railway redeploy) and verify DB-backed self-healing restore
    $freshEmployee = $employment->employee->fresh();
    expect($freshEmployee?->photo_data)->not->toBeNull();

    Storage::disk('public')->delete($savedPath);
    Storage::disk('public')->assertMissing($savedPath);

    $this->actingAs($hrPpn)
        ->get('/storage/'.$savedPath)
        ->assertOk();

    Storage::disk('public')->assertExists($savedPath);
});

it('registers a new staff member and optional login account through the popup modal on ListEmployments', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    $besutAdmin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    $this->actingAs($besutAdmin);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($besut);
    app(BranchContext::class)->setBranch($besut);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    /** @var Department $department */
    $department = Department::query()->firstOrFail();
    /** @var Position $position */
    $position = Position::query()->firstOrFail();
    /** @var EmploymentType $employmentType */
    $employmentType = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    Livewire::test(ListEmployments::class)
        ->mountAction('addStaff')
        ->assertDontSee(__('hrppn.resources.employment.quick_create.user_role'))
        ->setActionData([
            'full_name' => 'Muhammad Amin bin Salleh',
            'ic_no' => '950819-11-5331',
            'phone' => '019-7778899',
            'staff_no' => '',
            'department_id' => $department->getKey(),
            'position_id' => $position->getKey(),
            'employment_type_id' => $employmentType->getKey(),
            'joined_at' => '2026-12-15',
            'current_basic_salary_rm' => '3100.00',
            'status' => 'active',
            'create_login_account' => true,
            'email' => 'amin.besut@ppn.test',
            'password' => 'AminBesut@2026!',
            'password_confirmation' => 'AminBesut@2026!',
        ])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    /** @var Employment $created */
    $created = Employment::query()
        ->whereHas('employee', fn ($q) => $q->where('full_name', 'Muhammad Amin bin Salleh'))
        ->firstOrFail();

    expect($created->staff_no)->toStartWith('PPKBESUT-');
    expect($created->current_basic_salary_sen)->toBe(310000);
    expect($created->employee->user?->email)->toBe('amin.besut@ppn.test');

    /** @var User $newStaffUser */
    $newStaffUser = $created->employee->user;
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());
    expect($newStaffUser->hasRole(SystemRole::Staff->value))->toBeTrue();
    $this->actingAs($newStaffUser);
    Filament::setTenant($besut);
    app(BranchContext::class)->setBranch($besut);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    $this->get(MyPayslipResource::getUrl('index', ['tenant' => $besut]))->assertOk();
    $this->get(MyClaimResource::getUrl('index', ['tenant' => $besut]))->assertOk();
    $this->get(MyAttendance::getUrl(['tenant' => $besut]))->assertOk();
});

it('registers staff without login and validates duplicate IC inside the add staff popup modal', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    $besutAdmin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    $this->actingAs($besutAdmin);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($besut);
    app(BranchContext::class)->setBranch($besut);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    /** @var Department $department */
    $department = Department::query()->firstOrFail();
    /** @var Position $position */
    $position = Position::query()->firstOrFail();
    /** @var EmploymentType $employmentType */
    $employmentType = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    Livewire::test(ListEmployments::class)
        ->callAction('addStaff', data: [
            'full_name' => 'Siti Nurhaliza Ahmad',
            'ic_no' => '960311-11-5442',
            'phone' => '013-8889900',
            'staff_no' => '',
            'department_id' => $department->getKey(),
            'position_id' => $position->getKey(),
            'employment_type_id' => $employmentType->getKey(),
            'joined_at' => '2026-12-15',
            'current_basic_salary_rm' => '2400.00',
            'status' => 'active',
            'create_login_account' => false,
        ])
        ->assertHasNoActionErrors();

    /** @var Employment $created */
    $created = Employment::query()
        ->whereHas('employee', fn ($q) => $q->where('full_name', 'Siti Nurhaliza Ahmad'))
        ->firstOrFail();

    expect($created->employee->user_id)->toBeNull();
    expect($created->employee->first_name)->toBe('Siti');
    expect($created->employee->last_name)->toBe('Nurhaliza Ahmad');

    Livewire::test(ListEmployments::class)
        ->callAction('addStaff', data: [
            'full_name' => 'Staf Duplikat',
            'ic_no' => '960311-11-5442',
            'phone' => '013-8889901',
            'staff_no' => '',
            'department_id' => $department->getKey(),
            'position_id' => $position->getKey(),
            'employment_type_id' => $employmentType->getKey(),
            'joined_at' => '2026-12-15',
            'current_basic_salary_rm' => '2400.00',
            'status' => 'active',
            'create_login_account' => false,
        ])
        ->assertHasActionErrors(['ic_no']);
});

it('renders staff profile sections full width inside the right card without half-width gaps', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);
    /** @var Employment $employment */
    $employment = Employment::query()->where('branch_id', $besut->getKey())->firstOrFail();

    $viewResponse = $this->actingAs($besutAdmin)
        ->get("/admin/{$besut->code}/employments/{$employment->getKey()}")
        ->assertOk();

    $editResponse = $this->actingAs($besutAdmin)
        ->get("/admin/{$besut->code}/employments/{$employment->getKey()}/edit")
        ->assertOk();

    foreach ([$viewResponse, $editResponse] as $response) {
        $html = $response->getContent();
        expect($html)->toContain('--cols-default: repeat(1, minmax(0, 1fr))');
        expect($html)->not->toContain('--cols-lg: repeat(2, minmax(0, 1fr))');
        expect(preg_match('/<div[^>]*x-data="filamentSchema\([^"]*"[^>]*class="[^"]*\bfi-sc-has-gap\b/', $html))->toBe(0);
        expect(preg_match('/<div[^>]*class="[^"]*\bfi-sc-has-gap\b[^"]*"[^>]*style="[^"]*--cols-sm:\s*repeat\(2,\s*minmax\(0,\s*1fr\)\)/', $html))->toBe(1);

        $photoPos = strpos($html, 'hrppn-square-photo-upload');
        $firstNamePos = strpos($html, 'employee_data.first_name');
        expect($photoPos)->not->toBeFalse();
        expect($firstNamePos)->not->toBeFalse();
        expect($photoPos)->toBeLessThan((int) $firstNamePos);
    }

    $listHtml = $this->actingAs($besutAdmin)
        ->get("/admin/{$besut->code}/employments")
        ->assertOk()
        ->getContent();

    expect($listHtml)
        ->toContain('hrppn-table-avatar')
        ->toContain('data:image/svg+xml');
});

it('preserves existing admin role on staff login reset and restricts /users page to super admin only', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    $besutAdmin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    /** @var Employment $employment */
    $employment = Employment::query()
        ->withoutGlobalScope('branch')
        ->where('branch_id', $besut->getKey())
        ->whereHas('employee', fn ($q) => $q->where('user_id', $besutAdmin->getKey()))
        ->firstOrFail();

    // Non-SuperAdmin cannot access /users directly; admin management is SuperAdmin-only
    $this->actingAs($besutAdmin)
        ->get("/admin/{$besut->code}/users")
        ->assertForbidden();

    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($besut);
    app(BranchContext::class)->setBranch($besut);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    Livewire::test(EditEmployment::class, ['record' => $employment->getRouteKey()])
        ->mountAction('manageStaffLogin')
        ->setActionData([
            'password' => 'ResetKeepRole@2026!',
        ])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    $freshAdmin = $besutAdmin->fresh();
    expect(Hash::check('ResetKeepRole@2026!', $freshAdmin->password))->toBeTrue();
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());
    expect($freshAdmin->hasRole(SystemRole::BranchAdmin->value))->toBeTrue();
});

it('allows branch admin to appoint own-branch staff as assistant branch admin via manageStaffLogin without cross-branch or super admin escalation', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    $besutAdmin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    /** @var Employment $staffEmployment */
    $staffEmployment = Employment::query()
        ->withoutGlobalScope('branch')
        ->where('branch_id', $besut->getKey())
        ->whereHas('employee', fn ($q) => $q->whereNull('user_id'))
        ->orderBy('id')
        ->firstOrFail();

    $this->actingAs($besutAdmin);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($besut);
    app(BranchContext::class)->setBranch($besut);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    $allowedOptions = SyncStaffUserAccountAction::allowedRoleOptions($besut, $besutAdmin);
    expect(array_keys($allowedOptions))->toEqualCanonicalizing([
        SystemRole::BranchAdmin->value,
        SystemRole::Staff->value,
    ]);

    $this->get("/admin/{$besut->code}/employments/{$staffEmployment->getRouteKey()}")
        ->assertOk()
        ->assertSee(__('hrppn.resources.employment.login_account.role_badge_unlinked'));

    Livewire::test(EditEmployment::class, ['record' => $staffEmployment->getRouteKey()])
        ->callAction('manageStaffLogin', data: [
            'mode' => 'create',
            'name' => $staffEmployment->employee->full_name,
            'email' => 'pembantu.admin.bst@ppn.test',
            'password' => 'Pembantu@2026!',
            'role_name' => SystemRole::BranchAdmin->value,
            'is_active' => true,
        ])
        ->assertHasNoActionErrors();

    /** @var User $promoted */
    $promoted = User::query()->where('email', 'pembantu.admin.bst@ppn.test')->firstOrFail();
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());
    expect($promoted->hasRole(SystemRole::BranchAdmin->value))->toBeTrue();
    expect($promoted->isSuperAdmin())->toBeFalse();

    $this->get("/admin/{$besut->code}/employments/{$staffEmployment->getRouteKey()}")
        ->assertOk()
        ->assertSee('Admin Cawangan (HR PPK)');

    /** @var Employment $regularStaffEmployment */
    $regularStaffEmployment = Employment::query()
        ->withoutGlobalScope('branch')
        ->where('branch_id', $besut->getKey())
        ->whereHas('employee.user', fn ($q) => $q->where('email', 'staf.bst@ppn.test'))
        ->firstOrFail();

    $this->get("/admin/{$besut->code}/employments/{$regularStaffEmployment->getRouteKey()}")
        ->assertOk()
        ->assertSee(__('hrppn.resources.employment.login_account.role_badge_staff'));
});
