<?php

declare(strict_types=1);

use App\Enums\DocumentCategory;
use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\MaritalStatus;
use App\Enums\PcbCategory;
use App\Enums\ProfileUpdateStatus;
use App\Enums\TrainingStatus;
use App\Enums\TrainingType;
use App\Filament\Pages\MyProfile;
use App\Models\Activity;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\EmployeeTraining;
use App\Models\Employment;
use App\Models\EmploymentType;
use App\Models\ProfileUpdateRequest;
use App\Models\User;
use App\Services\Employee\ProfileUpdateRequestService;
use App\Support\BranchContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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

it('displays unmasked IC and bank account number on my-profile and supports detailed updates upon approval', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    /** @var User $staffUser */
    $staffUser = User::query()->where('email', 'staf.bst@ppn.test')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);

    /** @var Employee $employee */
    $employee = Employee::query()->where('user_id', $staffUser->getKey())->firstOrFail();
    $employee->update([
        'ic_no' => '910512-11-5321',
        'bank_name' => 'Maybank',
        'bank_account_no' => '162100998877',
    ]);

    /** @var Employment $employment */
    $employment = Employment::query()->where('employee_id', $employee->getKey())->firstOrFail();

    // Unmasked IC and bank account are rendered on my-profile
    $this->actingAs($staffUser)
        ->get("/admin/{$besut->code}/my-profile")
        ->assertOk()
        ->assertSee('910512-11-5321')
        ->assertSee('162100998877')
        ->assertDontSee('XXXXXX-XX-5321')
        ->assertDontSee('••••••••8877');

    Storage::fake('private');
    $docFile = UploadedFile::fake()->create('ic-copy.pdf', 100, 'application/pdf');
    $certFile = UploadedFile::fake()->create('cert.pdf', 100, 'application/pdf');

    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($besut);
    app(BranchContext::class)->setBranch($besut);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    Livewire::test(MyProfile::class)
        ->call('setActiveSection', 'bank_statutory')
        ->assertSet('activeSection', 'bank_statutory')
        ->fillForm([
            'first_name' => 'NURUL',
            'last_name' => 'HIDAYAH',
            'full_name' => 'NURUL HIDAYAH',
            'place_of_birth' => 'Kuala Besut',
            'gender' => Gender::Female->value,
            'marital_status' => MaritalStatus::Married->value,
            'epf_no' => 'EPF-998811',
            'socso_no' => 'SOCSO-223344',
            'pcb_category' => PcbCategory::MarriedSpouseWorking->value,
            'has_zakat' => true,
            'zakat_amount_rm' => '50.00',
            'spouses' => [
                [
                    'id' => null,
                    'name' => 'Mohd Faizal',
                    'ic_no' => '900202-11-5111',
                    'is_working' => true,
                    'employer_name' => 'PPN Terengganu',
                    'phone' => '013-9001122',
                ],
            ],
            'children' => [
                [
                    'id' => null,
                    'name' => 'Aisyah',
                    'ic_or_birth_cert_no' => '210101-11-0102',
                    'date_of_birth' => '2021-01-01',
                    'is_studying_tertiary' => false,
                    'is_disabled' => false,
                ],
            ],
            'emergency_contacts' => [
                [
                    'id' => null,
                    'name' => 'Mohd Faizal',
                    'relationship' => 'Suami',
                    'phone' => '013-9001122',
                    'address' => 'Kg Raja, Besut',
                    'is_primary' => true,
                ],
            ],
            'educations' => [
                [
                    'id' => null,
                    'level' => 'Ijazah Sarjana Muda',
                    'institution' => 'UMT',
                    'field_of_study' => 'Pengurusan Perniagaan',
                    'year_completed' => 2014,
                    'grade_or_cgpa' => '3.75',
                    'certificate_name' => 'BBA',
                ],
            ],
            'experiences' => [
                [
                    'id' => null,
                    'employer_name' => 'Syarikat Maju Sdn Bhd',
                    'position_title' => 'Eksekutif Akaun',
                    'start_date' => '2015-01-01',
                    'end_date' => '2018-12-31',
                    'responsibilities' => 'Pengurusan akaun dan bajet',
                ],
            ],
            'trainings' => [
                [
                    'id' => null,
                    'title' => 'Kursus Pengurusan Sumber Manusia',
                    'provider' => 'INTAN',
                    'certificate_no' => 'CERT-101',
                    'training_type' => TrainingType::External->value,
                    'status' => TrainingStatus::Completed->value,
                    'start_date' => '2026-03-01',
                    'end_date' => '2026-03-02',
                    'duration_hours' => 14,
                    'cost_rm' => '250.00',
                    'certificate_path' => [$certFile],
                ],
            ],
            'documents' => [
                [
                    'id' => null,
                    'category' => DocumentCategory::IcCopy->value,
                    'title' => 'Salinan Kad Pengenalan',
                    'file_path' => [$docFile],
                ],
            ],
            'reason' => 'Lengkapkan semua maklumat profil terkini',
        ])
        ->call('submitRequest')
        ->assertHasNoFormErrors();

    /** @var ProfileUpdateRequest $pending */
    $pending = ProfileUpdateRequest::query()->where('user_id', $staffUser->getKey())->latest('id')->firstOrFail();
    expect($pending->status)->toBe(ProfileUpdateStatus::Pending);
    expect($pending->payload)->toHaveKeys([
        'first_name',
        'last_name',
        'full_name',
        'place_of_birth',
        'gender',
        'marital_status',
        'epf_no',
        'socso_no',
        'pcb_category',
        'has_zakat',
        'zakat_amount_sen',
        'spouses',
        'children',
        'emergency_contacts',
        'educations',
        'experiences',
        'trainings',
        'documents',
    ]);

    app(ProfileUpdateRequestService::class)->approve($pending, $besutAdmin, 'Disemak dan diluluskan');

    $employee->refresh();
    expect($employee->full_name)->toBe('NURUL HIDAYAH');
    expect($employee->place_of_birth)->toBe('Kuala Besut');
    expect($employee->gender)->toBe(Gender::Female);
    expect($employee->marital_status)->toBe(MaritalStatus::Married);
    expect($employee->epf_no)->toBe('EPF-998811');
    expect($employee->pcb_category)->toBe(PcbCategory::MarriedSpouseWorking);
    expect($employee->has_zakat)->toBeTrue();
    expect($employee->zakat_amount_sen)->toBe(5000);
    expect($employee->spouses()->count())->toBe(1);
    expect($employee->children()->count())->toBe(1);
    expect($employee->emergencyContacts()->count())->toBe(1);
    expect($employee->educations()->count())->toBe(1);
    expect($employee->experiences()->count())->toBe(1);

    /** @var EmployeeTraining $training */
    $training = $employment->trainings()->firstOrFail();
    expect($training->cost_sen)->toBe(25000);

    /** @var EmployeeDocument $document */
    $document = $employee->documents()->firstOrFail();
    expect($document->title)->toBe('Salinan Kad Pengenalan');

    // Owning staff can download their own signed document & training certificate
    $this->actingAs($staffUser)->get($document->getSignedDownloadUrl())->assertOk();
    $this->actingAs($staffUser)->get((string) $training->getSignedDownloadUrl())->assertOk();

    // Re-mounting MyProfile with existing FileUploads in Repeaters and submitting a scalar edit preserves relations cleanly
    Livewire::test(MyProfile::class)
        ->fillForm([
            'phone' => '019-5556677',
        ])
        ->call('submitRequest')
        ->assertHasNoFormErrors();

    /** @var ProfileUpdateRequest $secondReq */
    $secondReq = ProfileUpdateRequest::query()->where('user_id', $staffUser->getKey())->latest('id')->firstOrFail();
    expect($secondReq->payload)->toBe(['phone' => '019-5556677']);
});

it('rejects duplicate IC updates across employees', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $staffUser */
    $staffUser = User::query()->where('email', 'staf.bst@ppn.test')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);
    /** @var Employment $employment */
    $employment = Employment::query()->whereHas('employee', fn ($q) => $q->where('user_id', $staffUser->getKey()))->firstOrFail();

    Employee::query()->create([
        'full_name' => 'Staf Lain',
        'ic_no' => '890909-11-5099',
    ]);

    expect(fn () => app(ProfileUpdateRequestService::class)->submit(
        employment: $employment,
        actor: $staffUser,
        input: ['ic_no' => '890909115099'],
    ))->toThrow(LogicException::class, __('hrppn.errors.profile_update_duplicate_ic'));
});
