<?php

declare(strict_types=1);

use App\Enums\BloodType;
use App\Enums\DisciplinaryActionType;
use App\Enums\DisciplinaryCategory;
use App\Enums\DisciplinarySeverity;
use App\Enums\DisciplinaryStatus;
use App\Enums\EducationLevel;
use App\Enums\EquipmentCategory;
use App\Enums\EquipmentCondition;
use App\Enums\EquipmentStatus;
use App\Enums\IcColor;
use App\Enums\TrainingStatus;
use App\Enums\TrainingType;
use App\Enums\WorkScheduleType;
use App\Filament\Resources\Employments\Pages\EditEmployment;
use App\Filament\Resources\Employments\Pages\ViewEmployment;
use App\Filament\Resources\Employments\RelationManagers\DisciplinaryRecordsRelationManager;
use App\Filament\Resources\Employments\RelationManagers\EquipmentsRelationManager;
use App\Filament\Resources\Employments\RelationManagers\TrainingsRelationManager;
use App\Models\Branch;
use App\Models\EmployeeDisciplinaryRecord;
use App\Models\EmployeeEquipment;
use App\Models\EmployeeTraining;
use App\Models\Employment;
use App\Models\User;
use App\Support\BranchContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed();
});

it('saves extended personal detail fields and staff policy settings from edit employment', function (): void {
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

    Livewire::test(EditEmployment::class, ['record' => $employment->getRouteKey()])
        ->call('setActiveSection', 'leave_policy')
        ->assertSet('activeSection', 'leave_policy')
        ->fillForm([
            'employee_data.first_name' => 'AZMAN',
            'employee_data.last_name' => 'YUSOP',
            'employee_data.old_ic_no' => 'A1234567',
            'employee_data.ic_color' => IcColor::Blue->value,
            'employee_data.place_of_birth' => 'Kuala Terengganu',
            'employee_data.blood_type' => BloodType::OPos->value,
            'employee_data.education_level' => EducationLevel::Bachelor->value,
            'employee_data.family_members_count' => 4,
            'policy_data.annual_leave_override_days' => 24,
            'policy_data.carry_forward_max_days' => 5,
            'policy_data.claim_eligible' => true,
            'policy_data.monthly_claim_limit_rm' => '1500.00',
            'policy_data.annual_claim_limit_rm' => '12000.00',
            'policy_data.work_schedule_type' => WorkScheduleType::Standard->value,
            'policy_data.work_start_time' => '08:30',
            'policy_data.work_end_time' => '17:30',
            'policy_data.grace_late_minutes' => 10,
            'policy_data.allow_mobile_checkin' => false,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $employee = $employment->employee->fresh();
    expect($employee)->not->toBeNull();
    expect($employee?->first_name)->toBe('AZMAN');
    expect($employee?->last_name)->toBe('YUSOP');
    expect($employee?->full_name)->toBe('AZMAN YUSOP');
    expect($employee?->old_ic_no)->toBe('A1234567');
    expect($employee?->ic_color)->toBe(IcColor::Blue);
    expect($employee?->place_of_birth)->toBe('Kuala Terengganu');
    expect($employee?->blood_type)->toBe(BloodType::OPos);
    expect($employee?->education_level)->toBe(EducationLevel::Bachelor);
    expect($employee?->family_members_count)->toBe(4);

    $policy = $employment->policySetting()->first();
    expect($policy)->not->toBeNull();
    expect($policy?->annual_leave_override_days)->toBe(24.0);
    expect($policy?->carry_forward_max_days)->toBe(5.0);
    expect($policy?->monthly_claim_limit_sen)->toBe(150000);
    expect($policy?->annual_claim_limit_sen)->toBe(1200000);
    expect($policy?->work_start_time)->toBe('08:30');
    expect($policy?->work_end_time)->toBe('17:30');
    expect($policy?->grace_late_minutes)->toBe(10);
    expect($policy?->allow_mobile_checkin)->toBeFalse();
});

it('allows HR to manage training, equipment, and disciplinary records on employment', function (): void {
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

    Livewire::test(TrainingsRelationManager::class, [
        'ownerRecord' => $employment,
        'pageClass' => EditEmployment::class,
    ])
        ->callTableAction('create', data: [
            'title' => 'Kursus Pengurusan Sumber Manusia',
            'provider' => 'INTAN',
            'certificate_no' => 'CERT-2026-001',
            'training_type' => TrainingType::Certification->value,
            'status' => TrainingStatus::Completed->value,
            'start_date' => '2026-05-10',
            'end_date' => '2026-05-12',
            'duration_hours' => 16,
            'cost_rm' => '450.00',
        ])
        ->assertHasNoTableActionErrors();

    expect(EmployeeTraining::query()->where('employment_id', $employment->getKey())->count())->toBe(1);

    /** @var EmployeeTraining $training */
    $training = EmployeeTraining::query()->where('employment_id', $employment->getKey())->firstOrFail();

    Livewire::test(TrainingsRelationManager::class, [
        'ownerRecord' => $employment,
        'pageClass' => EditEmployment::class,
    ])
        ->callTableAction('edit', $training, data: [
            'title' => 'Kursus Pengurusan Sumber Manusia Lanjutan',
            'training_type' => TrainingType::Certification->value,
            'status' => TrainingStatus::Completed->value,
            'cost_rm' => '600.00',
        ])
        ->assertHasNoTableActionErrors();

    expect($training->fresh()?->cost_sen)->toBe(60000);

    Livewire::test(TrainingsRelationManager::class, [
        'ownerRecord' => $employment,
        'pageClass' => ViewEmployment::class,
    ])
        ->assertTableActionHidden('create');

    Livewire::test(EquipmentsRelationManager::class, [
        'ownerRecord' => $employment,
        'pageClass' => EditEmployment::class,
    ])
        ->callTableAction('create', data: [
            'asset_code' => 'PPN-LAP-001',
            'name' => 'Dell Latitude 5440',
            'category' => EquipmentCategory::Laptop->value,
            'brand_model' => 'Dell Latitude',
            'serial_no' => 'SN-998877',
            'assigned_at' => '2026-01-15',
            'condition_on_issue' => EquipmentCondition::New->value,
            'status' => EquipmentStatus::Assigned->value,
        ])
        ->assertHasNoTableActionErrors();

    expect(EmployeeEquipment::query()->where('employment_id', $employment->getKey())->count())->toBe(1);

    /** @var EmployeeEquipment $equipment */
    $equipment = EmployeeEquipment::query()->where('employment_id', $employment->getKey())->firstOrFail();

    Livewire::test(EquipmentsRelationManager::class, [
        'ownerRecord' => $employment,
        'pageClass' => EditEmployment::class,
    ])
        ->callTableAction('edit', $equipment, data: [
            'name' => 'Dell Latitude 5440',
            'category' => EquipmentCategory::Laptop->value,
            'assigned_at' => '2026-01-15',
            'condition_on_issue' => EquipmentCondition::New->value,
            'status' => EquipmentStatus::Returned->value,
            'returned_at' => '2026-12-01',
            'condition_on_return' => EquipmentCondition::Good->value,
        ])
        ->assertHasNoTableActionErrors();

    expect($equipment->fresh()?->status)->toBe(EquipmentStatus::Returned);

    Livewire::test(DisciplinaryRecordsRelationManager::class, [
        'ownerRecord' => $employment,
        'pageClass' => EditEmployment::class,
    ])
        ->callTableAction('create', data: [
            'case_no' => 'DISC-2026-01',
            'title' => 'Kelewatan Berulang',
            'incident_date' => '2026-06-01',
            'category' => DisciplinaryCategory::Attendance->value,
            'action_type' => DisciplinaryActionType::VerbalWarning->value,
            'severity' => DisciplinarySeverity::Minor->value,
            'status' => DisciplinaryStatus::Resolved->value,
        ])
        ->assertHasNoTableActionErrors();

    expect(EmployeeDisciplinaryRecord::query()->where('employment_id', $employment->getKey())->count())->toBe(1);

    /** @var EmployeeDisciplinaryRecord $disciplinary */
    $disciplinary = EmployeeDisciplinaryRecord::query()->where('employment_id', $employment->getKey())->firstOrFail();

    Livewire::test(DisciplinaryRecordsRelationManager::class, [
        'ownerRecord' => $employment,
        'pageClass' => EditEmployment::class,
    ])
        ->callTableAction('delete', $disciplinary)
        ->assertHasNoTableActionErrors();

    expect(EmployeeDisciplinaryRecord::query()->where('employment_id', $employment->getKey())->count())->toBe(0);
});

it('preserves active section tab when clicking edit from ViewEmployment and cancelling from EditEmployment', function (): void {
    /** @var Branch $ppn */
    $ppn = Branch::query()->where('code', 'PPN')->firstOrFail();
    /** @var User $hrPpn */
    $hrPpn = User::query()->where('email', 'hrppn@ppn.test')->firstOrFail();

    /** @var Employment $employment */
    $employment = Employment::query()
        ->withoutGlobalScope('branch')
        ->where('branch_id', $ppn->getKey())
        ->where('is_archived', false)
        ->firstOrFail();

    $this->actingAs($hrPpn);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($ppn);
    app(BranchContext::class)->setBranch($ppn);
    app(PermissionRegistrar::class)->setPermissionsTeamId($ppn->getKey());

    $this->get("/admin/{$ppn->code}/employments/{$employment->getKey()}?section=compensation")
        ->assertOk()
        ->assertSee("/admin/{$ppn->code}/employments/{$employment->getKey()}/edit?section=compensation");

    Livewire::test(ViewEmployment::class, ['record' => $employment->getRouteKey()])
        ->call('setActiveSection', 'leave_policy')
        ->assertSee("/admin/{$ppn->code}/employments/{$employment->getKey()}/edit?section=leave_policy");

    $this->get("/admin/{$ppn->code}/employments/{$employment->getKey()}/edit?section=compensation")
        ->assertOk()
        ->assertSee("/admin/{$ppn->code}/employments/{$employment->getKey()}?section=compensation");

    Livewire::withQueryParams(['section' => 'compensation'])
        ->test(EditEmployment::class, ['record' => $employment->getRouteKey()])
        ->assertSet('activeSection', 'compensation')
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertSet('activeSection', 'compensation');
});
