<?php

declare(strict_types=1);

use App\Enums\EmploymentStatus;
use App\Enums\SalaryChangeReason;
use App\Filament\Pages\SalaryIncrements;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Employment;
use App\Models\EmploymentType;
use App\Models\SalaryHistory;
use App\Models\User;
use App\Support\BranchContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed();
});

it('applies mixed RM and percent increments and opens salary history popup on SalaryIncrements page', function (): void {
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    $admin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);
    Filament::setTenant($besut, isQuiet: true);
    $this->actingAs($admin);

    $empA = Employee::query()->create(['full_name' => 'Izzat RMInc', 'ic_no' => '910101-11-7001', 'date_of_birth' => '1991-01-01']);
    $jobA = Employment::query()->create([
        'employee_id' => $empA->getKey(),
        'staff_no' => 'BST-INC-01',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2024-01-01',
        'current_basic_salary_sen' => 200000,
        'status' => EmploymentStatus::Active,
    ]);

    $empB = Employee::query()->create(['full_name' => 'Jamilah PctInc', 'ic_no' => '910202-11-7002', 'date_of_birth' => '1991-02-02']);
    $jobB = Employment::query()->create([
        'employee_id' => $empB->getKey(),
        'staff_no' => 'BST-INC-02',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2024-01-01',
        'current_basic_salary_sen' => 300000,
        'status' => EmploymentStatus::Active,
    ]);

    Livewire::test(SalaryIncrements::class)
        ->assertOk()
        ->assertSee('Izzat RMInc')
        ->set('reason', SalaryChangeReason::AnnualIncrement->value)
        ->set('effectiveDate', '2027-01-01')
        ->set("inputs.{$jobA->getKey()}", '150')
        ->set("inputs.{$jobB->getKey()}", '5%')
        ->set("selected.{$jobA->getKey()}", true)
        ->set("selected.{$jobB->getKey()}", true)
        ->call('openConfirmModal')
        ->assertSet('showConfirmModal', true)
        ->assertSee('RM 300.00')
        ->call('saveIncrements')
        ->assertSet('showConfirmModal', false)
        ->call('openHistoryModal', $jobA->getKey())
        ->assertSet('showHistoryModal', true)
        ->assertSee('RM 2,000.00')
        ->assertSee('RM 2,150.00');

    expect($jobA->fresh()->current_basic_salary_sen)->toBe(215000)
        ->and($jobB->fresh()->current_basic_salary_sen)->toBe(315000)
        ->and(SalaryHistory::query()->where('employment_id', $jobA->getKey())->count())->toBe(1);
});

it('displays appointment date month, filters due staff, and warns on off-cycle increments', function (): void {
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    $admin = User::query()->where('email', 'admin.bst@ppn.test')->firstOrFail();
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);
    Filament::setTenant($besut, isQuiet: true);
    $this->actingAs($admin);

    $empMar = Employee::query()->create(['full_name' => 'Kamal LantikMac', 'ic_no' => '920303-11-7003', 'date_of_birth' => '1992-03-03']);
    $jobMar = Employment::query()->create([
        'employee_id' => $empMar->getKey(),
        'staff_no' => 'BST-INC-03',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2023-03-15',
        'current_basic_salary_sen' => 220000,
        'status' => EmploymentStatus::Active,
    ]);

    $empAug = Employee::query()->create(['full_name' => 'Lina LantikOgos', 'ic_no' => '920808-11-7004', 'date_of_birth' => '1992-08-08']);
    $jobAug = Employment::query()->create([
        'employee_id' => $empAug->getKey(),
        'staff_no' => 'BST-INC-04',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2022-08-10',
        'current_basic_salary_sen' => 240000,
        'status' => EmploymentStatus::Active,
    ]);

    // Filter to March (due month when effectiveDate is March 2027)
    Livewire::test(SalaryIncrements::class)
        ->set('effectiveDate', '2027-03-01')
        ->set('monthFilter', 'due')
        ->assertSee('Kamal LantikMac')
        ->assertSee('15/03/2023')
        ->assertDontSee('Lina LantikOgos')
        // Selecting an August-appointed staff while effective date is March triggers off-cycle warning
        ->set('monthFilter', '')
        ->set("inputs.{$jobMar->getKey()}", '100')
        ->set("inputs.{$jobAug->getKey()}", '100')
        ->set("selected.{$jobMar->getKey()}", true)
        ->set("selected.{$jobAug->getKey()}", true)
        ->call('openConfirmModal')
        ->assertSet('showConfirmModal', true)
        ->assertSee('Lina LantikOgos');
});
