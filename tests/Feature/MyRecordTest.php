<?php

declare(strict_types=1);

use App\Enums\AttendanceStatus;
use App\Enums\ClaimStatus;
use App\Enums\EmploymentStatus;
use App\Enums\HalfDayPeriod;
use App\Enums\LeaveStatus;
use App\Enums\OvertimeDayType;
use App\Enums\OvertimeStatus;
use App\Enums\PayrollStatus;
use App\Filament\Pages\MyRecord;
use App\Models\AttendanceLog;
use App\Models\Branch;
use App\Models\Claim;
use App\Models\ClaimItem;
use App\Models\ClaimType;
use App\Models\Employee;
use App\Models\Employment;
use App\Models\EmploymentType;
use App\Models\LeaveApplication;
use App\Models\LeaveType;
use App\Models\OvertimeRequest;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\User;
use App\Support\BranchContext;
use App\Support\MoneyHelper;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed();
});

it('denies access to MyRecord for users without a linked employee profile', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();

    $unlinked = User::query()->create([
        'name' => 'No Employee User',
        'email' => 'unlinked.record@ppn.test',
        'password' => 'Hrppn@2026!',
        'locale' => 'ms',
        'is_active' => true,
        'app_authentication_secret' => 'JBSWY3DPEHPK3PXP',
    ]);
    $unlinked->branches()->attach($besut->getKey());
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());
    $unlinked->assignRole('staff');

    $this->actingAs($unlinked)
        ->get("/admin/{$besut->code}/my-record")
        ->assertForbidden();
});

it('displays only the authenticated staff member records across all tabs and filters in MyRecord', function (): void {
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var User $staffUser */
    $staffUser = User::query()->where('email', 'staf.bst@ppn.test')->firstOrFail();
    $staffUser->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

    app(BranchContext::class)->setBranch($besut);

    /** @var Employment $staffEmployment */
    $staffEmployment = Employment::query()
        ->where('branch_id', $besut->getKey())
        ->whereHas('employee', fn ($q) => $q->where('user_id', $staffUser->getKey()))
        ->firstOrFail();

    /** @var EmploymentType $permanent */
    $permanent = EmploymentType::query()->firstOrFail();

    // Another employee in the same branch whose records must NOT leak into MyRecord
    $otherUser = User::query()->create([
        'name' => 'Other Staff',
        'email' => 'other.record@ppn.test',
        'password' => 'Hrppn@2026!',
        'locale' => 'ms',
        'is_active' => true,
    ]);
    $otherEmployee = Employee::query()->create([
        'branch_id' => $besut->getKey(),
        'user_id' => $otherUser->getKey(),
        'full_name' => 'Staf Lain Besut',
        'ic_no' => '910101-11-5001',
    ]);
    $otherEmployment = Employment::query()->create([
        'branch_id' => $besut->getKey(),
        'employee_id' => $otherEmployee->getKey(),
        'staff_no' => 'PPKBESUT-OTH-99',
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2022-01-01',
        'current_basic_salary_sen' => 300000,
        'status' => EmploymentStatus::Active,
    ]);

    /** @var LeaveType $leaveType */
    $leaveType = LeaveType::query()->where('branch_id', $besut->getKey())->firstOrFail();
    /** @var ClaimType $claimType */
    $claimType = ClaimType::query()->where('branch_id', $besut->getKey())->firstOrFail();

    // 1. Leave (full day)
    LeaveApplication::query()->create([
        'branch_id' => $besut->getKey(),
        'employment_id' => $staffEmployment->getKey(),
        'employee_id' => $staffEmployment->employee_id,
        'leave_type_id' => $leaveType->getKey(),
        'start_date' => '2026-06-10',
        'end_date' => '2026-06-11',
        'is_half_day' => false,
        'days_count' => 2.0,
        'reason' => 'Cuti kampung saya',
        'status' => LeaveStatus::Approved,
        'applied_at' => now(),
    ]);
    LeaveApplication::query()->create([
        'branch_id' => $besut->getKey(),
        'employment_id' => $otherEmployment->getKey(),
        'employee_id' => $otherEmployee->getKey(),
        'leave_type_id' => $leaveType->getKey(),
        'start_date' => '2026-06-12',
        'end_date' => '2026-06-12',
        'is_half_day' => false,
        'days_count' => 1.0,
        'reason' => 'RAHSIA CUTI ORANG LAIN',
        'status' => LeaveStatus::Approved,
        'applied_at' => now(),
    ]);

    // 2. Timeoff (half day)
    LeaveApplication::query()->create([
        'branch_id' => $besut->getKey(),
        'employment_id' => $staffEmployment->getKey(),
        'employee_id' => $staffEmployment->employee_id,
        'leave_type_id' => $leaveType->getKey(),
        'start_date' => '2026-07-03',
        'end_date' => '2026-07-03',
        'is_half_day' => true,
        'half_day_period' => HalfDayPeriod::Morning,
        'days_count' => 0.5,
        'reason' => 'Temujanji klinik pagi',
        'status' => LeaveStatus::Pending,
        'applied_at' => now(),
    ]);

    // 3. Expenses / Claim + Voucher
    $claim = Claim::query()->create([
        'branch_id' => $besut->getKey(),
        'employment_id' => $staffEmployment->getKey(),
        'employee_id' => $staffEmployment->employee_id,
        'claim_no' => 'CLM-REC-001',
        'title' => 'Tuntutan Perjalanan Kursus',
        'claim_month' => 8,
        'claim_year' => 2026,
        'total_amount_sen' => 18500,
        'pay_with_payroll' => false,
        'status' => ClaimStatus::Approved,
        'submitted_at' => now(),
    ]);
    ClaimItem::query()->create([
        'claim_id' => $claim->getKey(),
        'claim_type_id' => $claimType->getKey(),
        'expense_date' => '2026-08-05',
        'description' => 'Tol dan minyak',
        'amount_sen' => 18500,
    ]);

    // 4. Overtime
    OvertimeRequest::query()->create([
        'branch_id' => $besut->getKey(),
        'employment_id' => $staffEmployment->getKey(),
        'employee_id' => $staffEmployment->employee_id,
        'work_date' => '2026-09-14',
        'day_type' => OvertimeDayType::Normal,
        'hours' => 3.0,
        'hourly_rate_sen' => 1500,
        'multiplier_bps' => 150,
        'calculated_amount_sen' => 6750,
        'reason' => 'Kerja audit stok malam',
        'status' => OvertimeStatus::Approved,
    ]);

    // 5. Attendance
    AttendanceLog::query()->create([
        'branch_id' => $besut->getKey(),
        'employment_id' => $staffEmployment->getKey(),
        'employee_id' => $staffEmployment->employee_id,
        'work_date' => '2026-10-02',
        'clock_in_at' => '2026-10-02 08:05:00',
        'clock_out_at' => '2026-10-02 17:02:00',
        'status' => AttendanceStatus::Present,
        'late_minutes' => 0,
        'early_leave_minutes' => 0,
        'notes' => 'Hadir tepat pada masanya',
    ]);

    // 6. Payment: Salary Payroll + Yearly Statement
    $run = PayrollRun::query()->create([
        'branch_id' => $besut->getKey(),
        'year' => 2026,
        'month' => 11,
        'period_label' => 'November 2026',
        'status' => PayrollStatus::Approved,
    ]);
    PayrollItem::query()->create([
        'branch_id' => $besut->getKey(),
        'payroll_run_id' => $run->getKey(),
        'employment_id' => $staffEmployment->getKey(),
        'employee_id' => $staffEmployment->employee_id,
        'staff_no' => $staffEmployment->staff_no,
        'employee_name' => $staffEmployment->employee->full_name,
        'basic_salary_sen' => 320000,
        'total_allowances_sen' => 30000,
        'overtime_sen' => 0,
        'gross_salary_sen' => 350000,
        'epf_employee_sen' => 38500,
        'socso_employee_sen' => 1725,
        'eis_employee_sen' => 690,
        'pcb_sen' => 5000,
        'zakat_sen' => 0,
        'total_deductions_sen' => 45915,
        'net_salary_sen' => 304085,
        'total_employer_cost_sen' => 400000,
    ]);

    $this->actingAs($staffUser);
    $this->get("/admin/{$besut->code}/my-record")->assertOk();

    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($besut);
    app(BranchContext::class)->setBranch($besut);
    app(PermissionRegistrar::class)->setPermissionsTeamId($besut->getKey());

    Livewire::test(MyRecord::class)
        ->assertSee('Cuti kampung saya')
        ->assertDontSee('RAHSIA CUTI ORANG LAIN')
        ->set('draftStatus', LeaveStatus::Rejected->value)
        ->call('applyFilters')
        ->assertDontSee('Cuti kampung saya')
        ->call('resetFilters')
        ->assertSee('Cuti kampung saya')
        ->call('setActiveTab', 'timeoff')
        ->assertSee('Temujanji klinik pagi')
        ->call('setActiveTab', 'expenses')
        ->assertSee('CLM-REC-001')
        ->assertSee('Tuntutan Perjalanan Kursus')
        ->call('setActiveTab', 'overtime')
        ->assertSee('Kerja audit stok malam')
        ->call('setActiveTab', 'attendance')
        ->assertSee('Hadir tepat pada masanya')
        ->call('setActiveTab', 'payment')
        ->assertSee('November 2026')
        ->assertSee('RM 3,040.85')
        ->call('setPaymentSubTab', 'payment_voucher')
        ->assertSee('CLM-REC-001')
        ->call('setPaymentSubTab', 'yearly_statement')
        ->assertSee('2026')
        ->assertSee(MoneyHelper::formatCents(
            (int) PayrollItem::query()
                ->where('employee_id', $staffEmployment->employee_id)
                ->whereHas('payrollRun', fn ($q) => $q->where('year', 2026)->whereIn('status', [PayrollStatus::Approved->value, PayrollStatus::Locked->value]))
                ->sum('gross_salary_sen'),
        ));
});
