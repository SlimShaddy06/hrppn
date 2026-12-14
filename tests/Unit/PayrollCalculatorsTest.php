<?php

declare(strict_types=1);

use App\Enums\EmploymentStatus;
use App\Enums\MaritalStatus;
use App\Enums\OvertimeDayType;
use App\Enums\PcbCategory;
use App\Enums\ProrateMethod;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\EmployeeChild;
use App\Models\Employment;
use App\Models\EmploymentType;
use App\Models\PublicHoliday;
use App\Services\Payroll\EisCalculator;
use App\Services\Payroll\EpfCalculator;
use App\Services\Payroll\OvertimeCalculator;
use App\Services\Payroll\PcbCalculator;
use App\Services\Payroll\ProrateCalculator;
use App\Services\Payroll\SocsoCalculator;
use App\Support\BranchContext;
use Carbon\CarbonImmutable;
use Database\Seeders\BranchSeeder;
use Database\Seeders\EmploymentTypeSeeder;
use Database\Seeders\SettingSeeder;
use Database\Seeders\StatutoryRateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([
        BranchSeeder::class,
        SettingSeeder::class,
        EmploymentTypeSeeder::class,
        StatutoryRateSeeder::class,
    ]);
});

function makeTestEmployment(array $employeeOverrides = [], array $employmentOverrides = []): Employment
{
    /** @var Branch $besut */
    $besut = Branch::query()->where('code', 'PPKBESUT')->firstOrFail();
    /** @var EmploymentType $permanent */
    $permanent = EmploymentType::query()->where('code', 'PERMANENT')->firstOrFail();

    app(BranchContext::class)->setBranch($besut);

    static $seq = 0;
    $seq++;

    /** @var Employee $employee */
    $employee = Employee::query()->create(array_merge([
        'full_name' => "Test Staff {$seq}",
        'ic_no' => sprintf('900101-11-%04d', 5000 + $seq),
        'date_of_birth' => '1990-01-01',
        'marital_status' => MaritalStatus::Single,
        'pcb_category' => PcbCategory::Single,
        'epf_employee_rate' => null,
        'has_zakat' => false,
    ], $employeeOverrides));

    /** @var Employment $employment */
    $employment = Employment::query()->create(array_merge([
        'employee_id' => $employee->getKey(),
        'staff_no' => "PPKBESUT-UNIT-{$seq}",
        'employment_type_id' => $permanent->getKey(),
        'joined_at' => '2024-01-01',
        'current_basic_salary_sen' => 300000,
        'status' => EmploymentStatus::Active,
    ], $employmentOverrides));

    return $employment->fresh(['branch', 'employee.children', 'employmentType']);
}

it('calculates EPF standard 11% employee and 13% employer for salary <= RM 5,000', function (): void {
    $employment = makeTestEmployment([], ['current_basic_salary_sen' => 300000]);
    $epf = app(EpfCalculator::class)->calculate($employment, 300000, CarbonImmutable::create(2027, 1, 31));

    expect($epf)->toBe(['employee_sen' => 33000, 'employer_sen' => 39000]);
});

it('calculates EPF 12% employer rate for salary above RM 5,000', function (): void {
    $employment = makeTestEmployment([], ['current_basic_salary_sen' => 600000]);
    $epf = app(EpfCalculator::class)->calculate($employment, 600000, CarbonImmutable::create(2027, 1, 31));

    expect($epf)->toBe(['employee_sen' => 66000, 'employer_sen' => 72000]);
});

it('calculates EPF above-60 rate (0% employee, 4% employer)', function (): void {
    $employment = makeTestEmployment(['date_of_birth' => '1960-01-01'], ['current_basic_salary_sen' => 400000]);
    $epf = app(EpfCalculator::class)->calculate($employment, 400000, CarbonImmutable::create(2027, 1, 31));

    expect($epf)->toBe(['employee_sen' => 0, 'employer_sen' => 16000]);
});

it('honors higher voluntary employee EPF contribution rate', function (): void {
    $employment = makeTestEmployment(['epf_employee_rate' => 13], ['current_basic_salary_sen' => 400000]);
    $epf = app(EpfCalculator::class)->calculate($employment, 400000, CarbonImmutable::create(2027, 1, 31));

    expect($epf['employee_sen'])->toBe(52000);
});

it('returns zero EPF for non-EPF-eligible employment type', function (): void {
    /** @var EmploymentType $intern */
    $intern = EmploymentType::query()->where('code', 'INTERN')->firstOrFail();
    $employment = makeTestEmployment([], ['employment_type_id' => $intern->getKey(), 'current_basic_salary_sen' => 120000]);
    $epf = app(EpfCalculator::class)->calculate($employment, 120000, CarbonImmutable::create(2027, 1, 31));

    expect($epf)->toBe(['employee_sen' => 0, 'employer_sen' => 0]);
});

it('calculates SOCSO category 1 and category 2 (60+) including RM 6,000 ceiling', function (): void {
    $under60 = makeTestEmployment([], ['current_basic_salary_sen' => 800000]);
    $above60 = makeTestEmployment(['date_of_birth' => '1960-01-01'], ['current_basic_salary_sen' => 800000]);

    $periodEnd = CarbonImmutable::create(2027, 1, 31);
    $cat1 = app(SocsoCalculator::class)->calculate($under60, 800000, $periodEnd);
    $cat2 = app(SocsoCalculator::class)->calculate($above60, 800000, $periodEnd);

    expect($cat1)->toBe(['employee_sen' => 2975, 'employer_sen' => 10415]);
    expect($cat2)->toBe(['employee_sen' => 0, 'employer_sen' => 7440]);
});

it('calculates EIS for under 60 and exempts employees aged 60 and above', function (): void {
    $under60 = makeTestEmployment([], ['current_basic_salary_sen' => 800000]);
    $above60 = makeTestEmployment(['date_of_birth' => '1960-01-01'], ['current_basic_salary_sen' => 800000]);

    $periodEnd = CarbonImmutable::create(2027, 1, 31);
    expect(app(EisCalculator::class)->calculate($under60, 800000, $periodEnd))->toBe(['employee_sen' => 1190, 'employer_sen' => 1190]);
    expect(app(EisCalculator::class)->calculate($above60, 800000, $periodEnd))->toBe(['employee_sen' => 0, 'employer_sen' => 0]);
});

it('returns zero PCB below taxable threshold and positive PCB for higher incomes', function (): void {
    $lowIncome = makeTestEmployment();
    $highIncome = makeTestEmployment();

    $pcbLow = app(PcbCalculator::class)->calculate($lowIncome, 150000, 16500, 0);
    $pcbHigh = app(PcbCalculator::class)->calculate($highIncome, 700000, 77000, 0);

    expect($pcbLow)->toBe(0);
    expect($pcbHigh)->toBeGreaterThan(0);
    expect($pcbHigh % 5)->toBe(0);
});

it('reduces PCB for non-working spouse, children, and zakat rebate', function (): void {
    $single = makeTestEmployment(['pcb_category' => PcbCategory::Single]);
    $marriedWithKids = makeTestEmployment(['pcb_category' => PcbCategory::MarriedSpouseNotWorking]);

    EmployeeChild::query()->create([
        'branch_id' => $marriedWithKids->branch_id,
        'employee_id' => $marriedWithKids->employee_id,
        'name' => 'Anak IPT',
        'is_studying_tertiary' => true,
        'is_disabled' => false,
    ]);
    $marriedWithKids->load('employee.children');

    $pcbCalc = app(PcbCalculator::class);
    $singlePcb = $pcbCalc->calculate($single, 600000, 66000, 0);
    $marriedPcb = $pcbCalc->calculate($marriedWithKids, 600000, 66000, 0);
    $marriedWithZakatPcb = $pcbCalc->calculate($marriedWithKids, 600000, 66000, 5000);

    expect($marriedPcb)->toBeLessThan($singlePcb);
    expect($marriedWithZakatPcb)->toBeLessThanOrEqual($marriedPcb);
});

it('calculates overtime pay for normal (1.5x), rest day (2.0x), and public holiday (3.0x)', function (): void {
    $employment = makeTestEmployment([], ['current_basic_salary_sen' => 260000]); // RM 2,600 => RM 100/day => RM 12.50/hr
    $ot = app(OvertimeCalculator::class);

    $normal = $ot->calculate($employment, OvertimeDayType::Normal, 2.0);
    $rest = $ot->calculate($employment, OvertimeDayType::RestDay, 2.0);
    $holiday = $ot->calculate($employment, OvertimeDayType::PublicHoliday, 2.0);

    expect($normal['hourly_rate_sen'])->toBe(1250);
    expect($normal['amount_sen'])->toBe(3750);   // 12.50 * 1.5 * 2 = RM 37.50
    expect($rest['amount_sen'])->toBe(5000);     // 12.50 * 2.0 * 2 = RM 50.00
    expect($holiday['amount_sen'])->toBe(7500);  // 12.50 * 3.0 * 2 = RM 75.00
});

it('detects Terengganu rest days (Friday/Saturday) and public holidays for OT', function (): void {
    $employment = makeTestEmployment();
    $branch = $employment->branch;

    PublicHoliday::query()->create([
        'branch_id' => $branch->getKey(),
        'state_code' => 'TRG',
        'name_ms' => 'Cuti Ujian OT',
        'name_en' => 'OT Test Holiday',
        'date' => '2027-04-04', // Sunday
        'is_recurring' => false,
        'is_active' => true,
    ]);

    $ot = app(OvertimeCalculator::class);
    expect($ot->detectDayType($branch, CarbonImmutable::parse('2027-04-04')))->toBe(OvertimeDayType::PublicHoliday);
    expect($ot->detectDayType($branch, CarbonImmutable::parse('2027-04-02')))->toBe(OvertimeDayType::RestDay); // Friday
    expect($ot->detectDayType($branch, CarbonImmutable::parse('2027-04-05')))->toBe(OvertimeDayType::Normal);  // Monday
});

it('checks OT salary eligibility cap', function (): void {
    $eligible = makeTestEmployment([], ['current_basic_salary_sen' => 350000]);
    $aboveCap = makeTestEmployment([], ['current_basic_salary_sen' => 550000]);

    $ot = app(OvertimeCalculator::class);
    expect($ot->isEligible($eligible))->toBeTrue();
    expect($ot->isEligible($aboveCap))->toBeFalse();
});

it('prorates mid-month joiner using calendar days', function (): void {
    $employment = makeTestEmployment([], [
        'joined_at' => '2027-04-16',
        'current_basic_salary_sen' => 300000,
    ]);

    $result = app(ProrateCalculator::class)->calculate(
        $employment,
        CarbonImmutable::create(2027, 4, 1),
        CarbonImmutable::create(2027, 4, 30),
        ProrateMethod::CalendarDays,
    );

    // April has 30 days; April 16..30 inclusive = 15 days = 50%
    expect($result['is_prorated'])->toBeTrue();
    expect($result['active_units'])->toBe(15);
    expect($result['total_units'])->toBe(30);
    expect($result['amount_sen'])->toBe(150000);
});

it('prorates mid-month leaver using Terengganu working days and fixed 26-day method', function (): void {
    $employment = makeTestEmployment([], [
        'joined_at' => '2024-01-01',
        'terminated_at' => '2027-03-11',
        'status' => EmploymentStatus::Terminated,
        'current_basic_salary_sen' => 260000,
    ]);

    $periodStart = CarbonImmutable::create(2027, 3, 1);
    $periodEnd = CarbonImmutable::create(2027, 3, 31);

    $workingResult = app(ProrateCalculator::class)->calculate($employment, $periodStart, $periodEnd, ProrateMethod::WorkingDays);
    $fixed26Result = app(ProrateCalculator::class)->calculate($employment, $periodStart, $periodEnd, ProrateMethod::Fixed26);

    expect($workingResult['is_prorated'])->toBeTrue();
    expect($workingResult['active_units'])->toBeGreaterThan(0);
    expect($workingResult['amount_sen'])->toBeLessThan(260000);

    expect($fixed26Result['total_units'])->toBe(26);
    expect($fixed26Result['amount_sen'])->toBeLessThan(260000);
});

it('does not prorate full-month active employees', function (): void {
    $employment = makeTestEmployment([], [
        'joined_at' => '2024-01-01',
        'current_basic_salary_sen' => 320000,
    ]);

    $result = app(ProrateCalculator::class)->calculate(
        $employment,
        CarbonImmutable::create(2027, 3, 1),
        CarbonImmutable::create(2027, 3, 31),
    );

    expect($result['is_prorated'])->toBeFalse();
    expect($result['ratio'])->toBe(1.0);
    expect($result['amount_sen'])->toBe(320000);
});
