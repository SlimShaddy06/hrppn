<?php

declare(strict_types=1);

use App\Enums\EmploymentStatus;
use App\Filament\Resources\Employments\Pages\EditEmployment;
use App\Filament\Resources\Employments\RelationManagers\ExperiencesRelationManager;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\EmployeeExperience;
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

it('allows branch admin and hr ppn to create work experience records on employment', function (): void {
    /** @var Branch $ppn */
    $ppn = Branch::query()->where('code', 'PPN')->firstOrFail();
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $besutAdmin */
    $besutAdmin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    $besutAdmin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    /** @var User $hrPpn */
    $hrPpn = User::query()->where('email', 'hrppn@ppn.test')->firstOrFail();
    $hrPpn->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    /** @var EmploymentType $permanent */
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    Filament::setCurrentPanel(Filament::getPanel('admin'));

    app(BranchContext::class)->setBranch($besut);
    $empBst = Employee::query()->create(['full_name' => 'Staf Uji Pengalaman', 'ic_no' => '910101-11-5555']);
    $employmentBst = Employment::query()->create([
        'employee_id' => $empBst->getKey(),
        'staff_no' => 'PPKBESUT-EXP-1',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2024-01-01',
        'current_basic_salary_sen' => 250000,
        'status' => EmploymentStatus::Active,
    ]);

    $this->actingAs($besutAdmin);
    Filament::setTenant($besut);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    Livewire::test(ExperiencesRelationManager::class, [
        'ownerRecord' => $employmentBst,
        'pageClass' => EditEmployment::class,
    ])
        ->callTableAction('create', data: [
            'employer_name' => 'Syarikat Pertanian Jaya',
            'position_title' => 'Penyelia Tapak',
            'start_date' => '2020-01-01',
            'end_date' => '2023-12-31',
            'responsibilities' => 'Menyelia operasi ladang.',
        ])
        ->assertHasNoTableActionErrors();

    expect(EmployeeExperience::query()->where('employee_id', $empBst->getKey())->count())->toBe(1);

    app(BranchContext::class)->setBranch($ppn);
    $empPpn = Employee::query()->create(['full_name' => 'Staf PPN Uji', 'ic_no' => '920202-11-5556']);
    $employmentPpn = Employment::query()->create([
        'employee_id' => $empPpn->getKey(),
        'staff_no' => 'PPN-EXP-1',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2024-01-01',
        'current_basic_salary_sen' => 350000,
        'status' => EmploymentStatus::Active,
    ]);

    $this->actingAs($hrPpn);
    Filament::setTenant($ppn);
    app(PermissionRegistrar::class)->setPermissionsTeamId($ppn->getKey());

    Livewire::test(ExperiencesRelationManager::class, [
        'ownerRecord' => $employmentPpn,
        'pageClass' => EditEmployment::class,
    ])
        ->callTableAction('create', data: [
            'employer_name' => 'Agensi Contoh',
            'position_title' => 'Pegawai',
        ])
        ->assertHasNoTableActionErrors();

    expect(EmployeeExperience::query()->where('employee_id', $empPpn->getKey())->count())->toBe(1);
});
