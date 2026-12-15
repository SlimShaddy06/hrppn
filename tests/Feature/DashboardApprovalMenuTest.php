<?php

declare(strict_types=1);

use App\Enums\ClaimStatus;
use App\Enums\LeaveStatus;
use App\Enums\ProfileUpdateStatus;
use App\Models\Branch;
use App\Models\Claim;
use App\Models\Employment;
use App\Models\LeaveApplication;
use App\Models\LeaveType;
use App\Models\ProfileUpdateRequest;
use App\Models\User;
use App\Support\BranchContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed();
});

it('displays approval quick menu on dashboard with branch-isolated pending counts', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var Branch $ppn */
    $ppn = Branch::query()->where('code', 'PPN')->firstOrFail();

    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    $besutAdmin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    /** @var User $hrPpn */
    $hrPpn = User::query()->where('email', 'hrppn@ppn.test')->firstOrFail();
    $hrPpn->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    /** @var User $besutStaff */
    $besutStaff = User::query()->where('email', 'staf.bst@ppn.test')->firstOrFail();

    /** @var Employment $besutEmployment */
    $besutEmployment = Employment::query()
        ->withoutGlobalScope('branch')
        ->where('branch_id', $besut->getKey())
        ->whereHas('employee', fn ($q) => $q->where('user_id', $besutStaff->getKey()))
        ->firstOrFail();

    /** @var LeaveType $leaveType */
    $leaveType = LeaveType::query()->firstOrFail();

    LeaveApplication::query()->create([
        'branch_id' => $besut->getKey(),
        'employment_id' => $besutEmployment->getKey(),
        'employee_id' => $besutEmployment->employee_id,
        'leave_type_id' => $leaveType->getKey(),
        'start_date' => '2026-12-22',
        'end_date' => '2026-12-23',
        'days_count' => 2,
        'reason' => 'Urusan keluarga',
        'status' => LeaveStatus::Pending->value,
        'applied_at' => now(),
    ]);

    Claim::query()->create([
        'branch_id' => $besut->getKey(),
        'employment_id' => $besutEmployment->getKey(),
        'employee_id' => $besutEmployment->employee_id,
        'claim_no' => 'CLM-BST-TEST-001',
        'title' => 'Tuntutan Perjalanan',
        'claim_month' => 12,
        'claim_year' => 2026,
        'total_amount_sen' => 12500,
        'status' => ClaimStatus::Pending->value,
        'submitted_at' => now(),
    ]);

    ProfileUpdateRequest::query()->create([
        'branch_id' => $besut->getKey(),
        'employment_id' => $besutEmployment->getKey(),
        'employee_id' => $besutEmployment->employee_id,
        'user_id' => $besutStaff->getKey(),
        'payload' => ['phone' => '019-1112233'],
        'previous_snapshot' => ['phone' => $besutEmployment->employee->phone],
        'status' => ProfileUpdateStatus::Pending->value,
    ]);

    // PPK Besut Admin sees all 3 pending approvals for PPK Besut
    $this->actingAs($besutAdmin);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($besut);
    app(BranchContext::class)->setBranch($besut);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    $this->get("/admin/{$besut->code}")
        ->assertOk()
        ->assertSee(__('hrppn.dashboard.approval_heading'))
        ->assertSee(__('hrppn.dashboard.approval_leave'))
        ->assertSee(__('hrppn.dashboard.approval_claims'))
        ->assertSee(__('hrppn.dashboard.approval_overtime'))
        ->assertSee(__('hrppn.dashboard.approval_payroll'))
        ->assertSee(__('hrppn.dashboard.approval_profile'))
        ->assertSee(__('hrppn.dashboard.approval_tp1'))
        ->assertSee('>3<', false);

    // PPN Admin does NOT see PPK Besut pending approvals
    $this->actingAs($hrPpn);
    Filament::setTenant($ppn);
    app(BranchContext::class)->setBranch($ppn);
    app(PermissionRegistrar::class)->setPermissionsTeamId($ppn->getKey());

    $this->get("/admin/{$ppn->code}")
        ->assertOk()
        ->assertSee(__('hrppn.dashboard.approval_heading'))
        ->assertDontSee('>3<', false);
});
