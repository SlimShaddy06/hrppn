<?php

declare(strict_types=1);

use App\Enums\EmploymentStatus;
use App\Enums\ProfileUpdateStatus;
use App\Filament\Pages\MyProfile;
use App\Models\Activity;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Employment;
use App\Models\EmploymentType;
use App\Models\ProfileUpdateRequest;
use App\Models\User;
use App\Services\Employee\ProfileUpdateRequestService;
use App\Support\BranchContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed();
});

it('allows staff to submit profile/bank/phone/address updates and applies them upon HR approval with encryption and audit', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    /** @var User $staffUser */
    $staffUser = User::query()->where('email', 'staf.bst@ppn.test')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);

    /** @var Employee $employee */
    $employee = Employee::query()->where('user_id', $staffUser->getKey())->firstOrFail();
    $oldPhone = $employee->phone;

    $this->actingAs($staffUser)->get("/admin/{$besut->code}/my-profile")->assertOk();

    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($besut);
    app(BranchContext::class)->setBranch($besut);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    Livewire::test(MyProfile::class)
        ->fillForm([
            'phone' => '019-9876543',
            'permanent_address' => 'Lot 88, Jalan Peladang, 22200 Besut, Terengganu',
            'correspondence_address' => 'Peti Surat 12, 22200 Besut, Terengganu',
            'bank_name' => 'Bank Islam Malaysia',
            'bank_account_no' => '13017020998877',
            'reason' => 'Tukar akaun gaji dan alamat terkini',
        ])
        ->call('submitRequest')
        ->assertHasNoFormErrors();

    /** @var ProfileUpdateRequest $pending */
    $pending = ProfileUpdateRequest::query()->where('user_id', $staffUser->getKey())->latest('id')->firstOrFail();
    expect($pending->status)->toBe(ProfileUpdateStatus::Pending);

    // Payload must be encrypted in raw DB column (never plaintext bank_account_no)
    $rawPayload = DB::table('profile_update_requests')->where('id', $pending->getKey())->value('payload');
    expect($rawPayload)->not->toContain('13017020998877');

    // Employee record must NOT change before admin approval
    $employee->refresh();
    expect($employee->phone)->toBe($oldPhone);

    // Admin approves
    app(ProfileUpdateRequestService::class)->approve($pending, $besutAdmin, 'Disahkan');

    $pending->refresh();
    $employee->refresh();

    expect($pending->status)->toBe(ProfileUpdateStatus::Approved);
    expect($employee->phone)->toBe('019-9876543');
    expect($employee->permanent_address)->toBe('Lot 88, Jalan Peladang, 22200 Besut, Terengganu');
    expect($employee->correspondence_address)->toBe('Peti Surat 12, 22200 Besut, Terengganu');
    expect($employee->bank_name)->toBe('Bank Islam Malaysia');
    expect($employee->bank_account_no)->toBe('13017020998877');

    // Activity log recorded on Employee update without exposing plaintext bank_account_no
    /** @var Activity $audit */
    $audit = Activity::query()
        ->where('subject_type', Employee::class)
        ->where('subject_id', $employee->getKey())
        ->where('event', 'updated')
        ->latest('id')
        ->firstOrFail();

    $rawActivityProps = (string) DB::table('activity_log')->where('id', $audit->getKey())->value('properties');
    expect($rawActivityProps)->not->toContain('13017020998877');
});

it('handles rejection, staff cancellation, and branch isolation for profile update approvals', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var Branch $kemaman */
    $kemaman = Branch::query()->where('code', 'PPKKEMAMAN')->firstOrFail();
    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    /** @var User $kemamanAdmin */
    $kemamanAdmin = User::query()->where('email', 'admin.kmn@ppn.test')->firstOrFail();
    /** @var User $staffUser */
    $staffUser = User::query()->where('email', 'staf.bst@ppn.test')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);
    /** @var Employment $employment */
    $employment = Employment::query()->whereHas('employee', fn ($q) => $q->where('user_id', $staffUser->getKey()))->firstOrFail();

    $service = app(ProfileUpdateRequestService::class);
    $request = $service->submit($employment, $staffUser, ['phone' => '011-11112222'], 'Kemaskini nombor');

    // Reject keeps original phone untouched
    $rejected = $service->reject($request, $besutAdmin, 'Nombor tidak sah');
    expect($rejected->status)->toBe(ProfileUpdateStatus::Rejected);
    expect($employment->employee->fresh()->phone)->not->toBe('011-11112222');

    // Staff cannot access admin approval list; Kemaman admin cannot view Besut approval list
    $this->actingAs($staffUser)->get("/admin/{$besut->code}/profile-update-requests")->assertForbidden();
    $this->actingAs($besutAdmin)->get("/admin/{$besut->code}/profile-update-requests")->assertOk();
    $this->actingAs($kemamanAdmin)->get("/admin/{$besut->code}/profile-update-requests")->assertNotFound();

    // Staff can cancel own pending request
    $second = $service->submit($employment, $staffUser, ['phone' => '012-33334444']);
    $cancelled = $service->cancel($second, $staffUser);
    expect($cancelled->status)->toBe(ProfileUpdateStatus::Cancelled);
});

it('renders modernized my-profile layout cleanly for PPK staff', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $besutStaff */
    $besutStaff = User::query()->where('email', 'staf.bst@ppn.test')->firstOrFail();

    $this->actingAs($besutStaff)
        ->get("/admin/{$besut->code}/my-profile")
        ->assertOk()
        ->assertSee(__('hrppn.my_profile.service_card_title'))
        ->assertSee(__('hrppn.my_profile.contact_card_title'))
        ->assertSee(__('hrppn.my_profile.account_security_btn'))
        ->assertSee('--cols-default: repeat(1, minmax(0, 1fr))');
});

it('renders modernized my-profile layout cleanly for PPN staff', function (): void {
    /** @var Branch $ppn */
    $ppn = Branch::query()->where('code', 'PPN')->firstOrFail();
    /** @var User $hrPpn */
    $hrPpn = User::query()->where('email', 'hrppn@ppn.test')->firstOrFail();

    app(BranchContext::class)->setBranch($ppn);
    $ppnEmp = Employment::query()->withoutGlobalScope('branch')->where('branch_id', $ppn->getKey())->first();
    if ($ppnEmp === null) {
        $empType = EmploymentType::query()->firstOrFail();
        $ppnEmployee = Employee::query()->create(['user_id' => $hrPpn->getKey(), 'full_name' => 'Staf PPN Demo', 'ic_no' => '900101-11-5009']);
        $ppnEmp = Employment::query()->create([
            'employee_id' => $ppnEmployee->getKey(),
            'staff_no' => 'PPN-DEMO-01',
            'employment_type_id' => $empType->getKey(),
            'joined_at' => '2026-01-01',
            'current_basic_salary_sen' => 350000,
            'status' => EmploymentStatus::Active,
            'is_archived' => false,
        ]);
    } else {
        $ppnEmp->update(['is_archived' => false]);
        $ppnEmp->employee->update(['user_id' => $hrPpn->getKey()]);
    }

    $this->actingAs($hrPpn)
        ->get("/admin/{$ppn->code}/my-profile")
        ->assertOk()
        ->assertSee($ppnEmp->staff_no)
        ->assertSee(__('hrppn.my_profile.service_card_title'));
});
