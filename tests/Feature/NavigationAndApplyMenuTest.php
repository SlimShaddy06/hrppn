<?php

declare(strict_types=1);

use App\Enums\HalfDayPeriod;
use App\Enums\LeaveStatus;
use App\Filament\Pages\ApplyTimeOff;
use App\Filament\Pages\LeaveCalendar;
use App\Filament\Pages\MyAttendance;
use App\Filament\Pages\MyProfile;
use App\Filament\Pages\MyRecord;
use App\Filament\Pages\MyTp1;
use App\Filament\Pages\OnlineUsers;
use App\Filament\Pages\StatutoryReports;
use App\Filament\Resources\Activities\ActivityResource;
use App\Filament\Resources\AttendanceLogs\AttendanceLogResource;
use App\Filament\Resources\Claims\ClaimResource;
use App\Filament\Resources\Employments\EmploymentResource;
use App\Filament\Resources\LeaveApplications\LeaveApplicationResource;
use App\Filament\Resources\LeaveEntitlements\LeaveEntitlementResource;
use App\Filament\Resources\MyClaims\MyClaimResource;
use App\Filament\Resources\MyLeaves\MyLeaveResource;
use App\Filament\Resources\MyOvertimes\MyOvertimeResource;
use App\Filament\Resources\MyPayslips\MyPayslipResource;
use App\Filament\Resources\OvertimeRequests\OvertimeRequestResource;
use App\Filament\Resources\ProfileUpdateRequests\ProfileUpdateRequestResource;
use App\Filament\Resources\PublicHolidays\PublicHolidayResource;
use App\Filament\Resources\Settings\SettingResource;
use App\Filament\Resources\Tp1Declarations\Tp1DeclarationResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\LeaveApplication;
use App\Models\LeaveType;
use App\Models\User;
use App\Support\BranchContext;
use BezhanSalleh\FilamentShield\Resources\Roles\RoleResource;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Facade;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed();
});

it('places Leave, Claim, and TimeOff inside the Apply sidebar group with zero role overlap for staff and admins', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $staffUser */
    $staffUser = User::query()->where('email', 'staf.bst@ppn.test')->firstOrFail();
    $staffUser->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    /** @var User $branchAdmin */
    $branchAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    /** @var User $superAdmin */
    $superAdmin = User::query()->where('email', 'superadmin@ppn.test')->firstOrFail();

    expect(MyLeaveResource::getNavigationGroup())->toBe(__('hrppn.nav.groups.apply'));
    expect(MyClaimResource::getNavigationGroup())->toBe(__('hrppn.nav.groups.apply'));
    expect(ApplyTimeOff::getNavigationGroup())->toBe(__('hrppn.nav.groups.apply'));
    expect(MyOvertimeResource::getNavigationGroup())->toBe(__('hrppn.nav.groups.apply'));

    // Staff sidebar visibility: ESS + Apply only, zero admin resources
    $this->actingAs($staffUser);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($besut);
    app(BranchContext::class)->setBranch($besut);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    expect(MyLeaveResource::canShowInApplyMenu())->toBeTrue();
    expect(MyClaimResource::canShowInApplyMenu())->toBeTrue();
    expect(ApplyTimeOff::canAccess())->toBeTrue();
    expect(MyProfile::canAccess())->toBeTrue();
    expect(MyRecord::canAccess())->toBeTrue();
    expect(MyAttendance::canAccess())->toBeTrue();
    expect(LeaveCalendar::getNavigationGroup())->toBe(__('hrppn.nav.groups.hr'));
    expect(MyOvertimeResource::canShowInApplyMenu())->toBeTrue();
    expect(MyOvertimeResource::shouldRegisterNavigation())->toBeFalse();
    expect(MyPayslipResource::shouldRegisterNavigation())->toBeTrue();
    expect(MyTp1::canAccess())->toBeTrue();

    // Verify rendered sidebar groups & sub-dropdown structure for staff
    $dashboardHtml = $this->get("/admin/{$besut->code}")->assertOk()->getContent();
    expect($dashboardHtml)
        ->toContain('hrppn-sidebar-parent-toggle')
        ->toContain(__('hrppn.nav.apply.leave_apply'))
        ->toContain(__('hrppn.nav.apply.claim_apply'))
        ->toContain(__('hrppn.nav.apply.timeoff_apply'))
        ->toContain(__('hrppn.nav.apply.overtime_apply'))
        ->not->toContain(__('hrppn.nav.groups.leave'));

    $staffNavGroups = collect(Filament::getNavigation())
        ->mapWithKeys(fn ($group): array => [(string) $group->getLabel() => collect($group->getItems())]);

    expect($staffNavGroups->has(__('hrppn.nav.groups.leave')))->toBeFalse();
    expect($staffNavGroups->has(__('hrppn.nav.groups.personal')))->toBeFalse();
    expect($staffNavGroups->has(__('hrppn.nav.groups.apply')))->toBeTrue();
    expect(MyProfile::getNavigationGroup())->toBe(__('hrppn.nav.groups.hr'));
    expect(MyRecord::getNavigationGroup())->toBe(__('hrppn.nav.groups.hr'));
    expect(MyAttendance::getNavigationGroup())->toBe(__('hrppn.nav.groups.hr'));
    expect(MyOvertimeResource::getNavigationGroup())->toBe(__('hrppn.nav.groups.apply'));
    expect(MyPayslipResource::getNavigationGroup())->toBe(__('hrppn.nav.groups.payroll'));
    expect(MyTp1::getNavigationGroup())->toBe(__('hrppn.nav.groups.payroll'));

    $applyItems = $staffNavGroups->get(__('hrppn.nav.groups.apply'));
    expect($applyItems)->toHaveCount(4);
    foreach ($applyItems as $parentItem) {
        expect($parentItem->getUrl())->toBeNull();
        expect(count($parentItem->getChildItems()))->toBe(2);
    }

    expect(LeaveApplicationResource::shouldRegisterNavigation())->toBeFalse();
    expect(LeaveEntitlementResource::shouldRegisterNavigation())->toBeFalse();
    expect(PublicHolidayResource::shouldRegisterNavigation())->toBeFalse();
    expect(ClaimResource::canViewAny())->toBeFalse();
    expect(OvertimeRequestResource::canViewAny())->toBeFalse();
    expect(AttendanceLogResource::canViewAny())->toBeFalse();
    expect(ProfileUpdateRequestResource::canViewAny())->toBeFalse();
    expect(ProfileUpdateRequestResource::shouldRegisterNavigation())->toBeFalse();
    expect(Tp1DeclarationResource::canViewAny())->toBeFalse();
    expect(EmploymentResource::canViewAny())->toBeFalse();
    expect(UserResource::shouldRegisterNavigation())->toBeFalse();
    expect(RoleResource::canViewAny())->toBeFalse();
    expect(SettingResource::shouldRegisterNavigation())->toBeFalse();
    expect(ActivityResource::shouldRegisterNavigation())->toBeFalse();
    expect(OnlineUsers::shouldRegisterNavigation())->toBeFalse();

    // Branch admin without linked Employee: admin resources visible, no ESS Apply clutter, no SuperAdmin Security/System
    $hasLinkedEmployee = Employee::query()->withoutGlobalScope('branch')->where('user_id', $branchAdmin->getKey())->exists();
    $this->app->forgetScopedInstances();
    Facade::clearResolvedInstances();
    $this->actingAs($branchAdmin);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($besut);
    app(BranchContext::class)->setBranch($besut);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    expect(LeaveApplicationResource::shouldRegisterNavigation())->toBeTrue();
    expect(LeaveCalendar::getNavigationGroup())->toBe(__('hrppn.nav.groups.hr'));
    expect(PublicHolidayResource::shouldRegisterNavigation())->toBeTrue();
    expect(ClaimResource::canViewAny())->toBeTrue();
    expect(EmploymentResource::canViewAny())->toBeTrue();
    expect(MyLeaveResource::canShowInApplyMenu())->toBe($hasLinkedEmployee);
    expect(MyClaimResource::canShowInApplyMenu())->toBe($hasLinkedEmployee);
    expect(ApplyTimeOff::canAccess())->toBe($hasLinkedEmployee);
    expect(UserResource::shouldRegisterNavigation())->toBeFalse();
    expect(SettingResource::shouldRegisterNavigation())->toBeFalse();
    expect(OnlineUsers::shouldRegisterNavigation())->toBeFalse();
    expect(ProfileUpdateRequestResource::shouldRegisterNavigation())->toBeFalse();
    expect(ProfileUpdateRequestResource::canViewAny())->toBeTrue();
    expect(Tp1DeclarationResource::shouldRegisterNavigation())->toBeFalse();
    expect(StatutoryReports::shouldRegisterNavigation())->toBeFalse();

    $adminNavUrls = collect(Filament::getNavigation())
        ->flatMap(fn ($group) => $group->getItems())
        ->map(fn ($item) => $item->getUrl())
        ->filter()
        ->values()
        ->all();

    expect($adminNavUrls)->not->toContain(ProfileUpdateRequestResource::getUrl('index'));
    expect($adminNavUrls)->not->toContain(Tp1DeclarationResource::getUrl('index'));
    expect($adminNavUrls)->not->toContain(StatutoryReports::getUrl());

    $adminNavGroups = collect(Filament::getNavigation())
        ->mapWithKeys(fn ($g): array => [(string) $g->getLabel() => collect($g->getItems())]);

    $adminGroupKeys = $adminNavGroups
        ->keys()
        ->filter()
        ->values()
        ->all();

    expect($adminGroupKeys)->toBe([
        __('hrppn.nav.groups.hr'),
        __('hrppn.nav.groups.payroll'),
        __('hrppn.nav.groups.leave'),
        __('hrppn.nav.groups.organization'),
    ]);

    if ($hasLinkedEmployee) {
        // Default Admin Mode shows only Admin menus and topbar "Tukar ke Akaun Sendiri" button
        $this->get("/admin/{$besut->code}")
            ->assertOk()
            ->assertSee(__('hrppn.view_mode.switch_to_personal'))
            ->assertSee(__('hrppn.dashboard.approval_heading'));

        // Switch to Personal Account (ESS Mode)
        $this->post('/view-mode/ess', ['tenant' => $besut->code])
            ->assertRedirect("/admin/{$besut->code}");

        $this->get("/admin/{$besut->code}")
            ->assertOk()
            ->assertSee(__('hrppn.view_mode.switch_to_admin'))
            ->assertSee(__('hrppn.dashboard.my_profile_summary'))
            ->assertDontSee(__('hrppn.dashboard.approval_heading'));

        $this->app->forgetScopedInstances();
        Facade::clearResolvedInstances();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($besut);
        app(BranchContext::class)->setBranch($besut);
        app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

        $personalNavGroups = collect(Filament::getNavigation())
            ->mapWithKeys(fn ($g): array => [(string) $g->getLabel() => collect($g->getItems())]);

        expect($personalNavGroups->has(__('hrppn.nav.groups.organization')))->toBeFalse();
        expect($personalNavGroups->has(__('hrppn.nav.groups.leave')))->toBeFalse();
        expect($personalNavGroups->has(__('hrppn.nav.groups.apply')))->toBeTrue();

        $personalApplyItems = $personalNavGroups->get(__('hrppn.nav.groups.apply'));
        expect($personalApplyItems)->toHaveCount(4);
        foreach ($personalApplyItems as $parentItem) {
            expect(count($parentItem->getChildItems()))->toBe(2);
        }

        // Switch back to Admin Account
        $this->post('/view-mode/admin', ['tenant' => $besut->code])
            ->assertRedirect("/admin/{$besut->code}");

        $this->get("/admin/{$besut->code}")
            ->assertOk()
            ->assertSee(__('hrppn.view_mode.switch_to_personal'))
            ->assertSee(__('hrppn.dashboard.approval_heading'));
    }

    // Pure staff does NOT see the view mode toggle button
    $this->actingAs($staffUser)
        ->get("/admin/{$besut->code}")
        ->assertOk()
        ->assertDontSee(__('hrppn.view_mode.switch_to_personal'))
        ->assertDontSee(__('hrppn.view_mode.switch_to_admin'));

    // HrPpn also routes personal menus into Personal Menu group (and keeps clean HR group when unlinked)
    /** @var Branch $ppn */
    $ppn = Branch::query()->where('code', 'PPN')->firstOrFail();
    $this->app->forgetScopedInstances();
    Facade::clearResolvedInstances();
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($ppn);
    /** @var User $hrPpn */
    $hrPpn = User::query()->where('email', 'hrppn@ppn.test')->firstOrFail();
    $this->actingAs($hrPpn);
    app(BranchContext::class)->setBranch($ppn);
    app(PermissionRegistrar::class)->setPermissionsTeamId($ppn->getKey());

    expect(MyProfile::getNavigationGroup())->toBe(__('hrppn.nav.groups.personal'));
    expect(MyOvertimeResource::getNavigationGroup())->toBe(__('hrppn.nav.groups.apply'));
    expect(MyTp1::getNavigationGroup())->toBe(__('hrppn.nav.groups.personal'));
    expect($hrPpn->canSwitchAccountViewMode())->toBeTrue();

    $this->get("/admin/{$ppn->code}")
        ->assertOk()
        ->assertSee(__('hrppn.view_mode.switch_to_personal'));

    app(PermissionRegistrar::class)->setPermissionsTeamId(null);
    $this->post('/view-mode/ess', ['tenant' => $ppn->code])
        ->assertRedirect("/admin/{$ppn->code}");

    $this->get("/admin/{$ppn->code}")
        ->assertOk()
        ->assertSee(__('hrppn.view_mode.switch_to_admin'))
        ->assertSee(__('hrppn.nav.apply.leave_apply'))
        ->assertSee(__('hrppn.nav.apply.claim_apply'))
        ->assertSee(__('hrppn.nav.apply.timeoff_apply'));

    $this->post('/view-mode/admin', ['tenant' => $ppn->code])
        ->assertRedirect("/admin/{$ppn->code}");

    // SuperAdmin sees aligned groups plus Security & System at the bottom without personal group changes
    $this->actingAs($superAdmin);
    expect(LeaveCalendar::getNavigationGroup())->toBe(__('hrppn.nav.groups.hr'));
    expect(MyProfile::getNavigationGroup())->toBe(__('hrppn.nav.groups.hr'));
    expect(MyOvertimeResource::getNavigationGroup())->toBe(__('hrppn.nav.groups.apply'));
    expect(UserResource::shouldRegisterNavigation())->toBeTrue();
    expect(SettingResource::shouldRegisterNavigation())->toBeTrue();
    expect(ActivityResource::shouldRegisterNavigation())->toBeTrue();
    expect(OnlineUsers::shouldRegisterNavigation())->toBeTrue();
    expect(ProfileUpdateRequestResource::shouldRegisterNavigation())->toBeFalse();
    expect(ProfileUpdateRequestResource::canViewAny())->toBeTrue();
    expect((int) EmploymentResource::getNavigationSort())->toBeLessThan((int) MyProfile::getNavigationSort());
    expect(MyOvertimeResource::getNavigationSort())->toBeLessThan((int) OvertimeRequestResource::getNavigationSort());
});

it('allows staff to submit and cancel a half-day TimeOff request under Apply -> TimeOff and view it in MyRecord', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $staffUser */
    $staffUser = User::query()->where('email', 'staf.bst@ppn.test')->firstOrFail();
    $staffUser->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    app(BranchContext::class)->setBranch($besut);

    /** @var LeaveType $annual */
    $annual = LeaveType::query()->where('branch_id', $besut->getKey())->where('code', 'AL')->firstOrFail();

    $this->actingAs($staffUser);
    $this->get("/admin/{$besut->code}/apply-time-off")
        ->assertOk()
        ->assertSee(__('hrppn.nav.groups.apply'));

    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($besut);
    app(BranchContext::class)->setBranch($besut);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    Livewire::test(ApplyTimeOff::class)
        ->fillForm([
            'leave_type_id' => $annual->getKey(),
            'work_date' => '2026-12-22',
            'half_day_period' => HalfDayPeriod::Morning->value,
            'reason' => 'Urusan bank pagi',
        ])
        ->call('submit')
        ->assertHasNoFormErrors();

    /** @var LeaveApplication $created */
    $created = LeaveApplication::query()
        ->whereDate('start_date', '2026-12-22')
        ->where('is_half_day', true)
        ->firstOrFail();

    expect($created->half_day_period)->toBe(HalfDayPeriod::Morning);
    expect((float) $created->days_count)->toBe(0.5);
    expect($created->status)->toBe(LeaveStatus::Pending);

    // Appears in MyRecord -> Timeoff tab
    Livewire::test(MyRecord::class)
        ->call('setActiveTab', 'timeoff')
        ->assertSee('Urusan bank pagi');

    // Staff cancels pending TimeOff
    Livewire::test(ApplyTimeOff::class)
        ->call('cancelRequest', $created->getKey());

    expect($created->fresh()?->status)->toBe(LeaveStatus::Cancelled);
});

it('hides ProfileUpdateRequestResource from sidebar while keeping its Dashboard approval tile accessible for admins', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $branchAdmin */
    $branchAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();

    $this->actingAs($branchAdmin)
        ->get("/admin/{$besut->code}")
        ->assertOk()
        ->assertSee("/admin/{$besut->code}/profile-update-requests");

    $this->actingAs($branchAdmin)
        ->get("/admin/{$besut->code}/profile-update-requests")
        ->assertOk();
});
