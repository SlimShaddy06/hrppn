<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PayrollLineType;
use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $payroll_run_id
 * @property int $employment_id
 * @property int $employee_id
 * @property string $staff_no
 * @property string $employee_name
 * @property string|null $ic_no_masked
 * @property string|null $department_name
 * @property string|null $position_name
 * @property string|null $epf_no
 * @property string|null $socso_no
 * @property string|null $income_tax_no
 * @property string|null $bank_name
 * @property string|null $bank_account_no_masked
 * @property int $basic_salary_sen
 * @property float $prorate_ratio
 * @property int $total_allowances_sen
 * @property int $overtime_sen
 * @property int $gross_salary_sen
 * @property int $epf_employee_sen
 * @property int $epf_employer_sen
 * @property int $socso_employee_sen
 * @property int $socso_employer_sen
 * @property int $eis_employee_sen
 * @property int $eis_employer_sen
 * @property int $pcb_sen
 * @property int $zakat_sen
 * @property int $other_deductions_sen
 * @property int $total_deductions_sen
 * @property int $net_salary_sen
 * @property int $total_employer_cost_sen
 * @property bool $has_minimum_wage_warning
 * @property int $minimum_wage_sen
 * @property bool $is_reviewed
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $review_note
 * @property string|null $review_hash
 * @property string|null $notes
 * @property-read PayrollRun $payrollRun
 * @property-read Employment $employment
 * @property-read Employee $employee
 * @property-read User|null $reviewer
 */
class PayrollItem extends Model
{
    use BelongsToBranch;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'payroll_run_id',
        'employment_id',
        'employee_id',
        'staff_no',
        'employee_name',
        'ic_no_masked',
        'department_name',
        'position_name',
        'epf_no',
        'socso_no',
        'income_tax_no',
        'bank_name',
        'bank_account_no_masked',
        'basic_salary_sen',
        'prorate_ratio',
        'total_allowances_sen',
        'overtime_sen',
        'gross_salary_sen',
        'epf_employee_sen',
        'epf_employer_sen',
        'socso_employee_sen',
        'socso_employer_sen',
        'eis_employee_sen',
        'eis_employer_sen',
        'pcb_sen',
        'zakat_sen',
        'other_deductions_sen',
        'total_deductions_sen',
        'net_salary_sen',
        'total_employer_cost_sen',
        'has_minimum_wage_warning',
        'minimum_wage_sen',
        'is_reviewed',
        'reviewed_by',
        'reviewed_at',
        'review_note',
        'review_hash',
        'notes',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'income_tax_no',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'income_tax_no' => 'encrypted',
            'basic_salary_sen' => 'integer',
            'prorate_ratio' => 'float',
            'total_allowances_sen' => 'integer',
            'overtime_sen' => 'integer',
            'gross_salary_sen' => 'integer',
            'epf_employee_sen' => 'integer',
            'epf_employer_sen' => 'integer',
            'socso_employee_sen' => 'integer',
            'socso_employer_sen' => 'integer',
            'eis_employee_sen' => 'integer',
            'eis_employer_sen' => 'integer',
            'pcb_sen' => 'integer',
            'zakat_sen' => 'integer',
            'other_deductions_sen' => 'integer',
            'total_deductions_sen' => 'integer',
            'net_salary_sen' => 'integer',
            'total_employer_cost_sen' => 'integer',
            'has_minimum_wage_warning' => 'boolean',
            'minimum_wage_sen' => 'integer',
            'is_reviewed' => 'boolean',
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * Build a deterministic hash of computed monetary fields so recomputing
     * preserves a staff member's review tick only when figures did not change.
     */
    public static function makeReviewHash(
        int $basicSalarySen,
        float $prorateRatio,
        int $totalAllowancesSen,
        int $overtimeSen,
        int $grossSalarySen,
        int $totalDeductionsSen,
        int $netSalarySen,
        int $totalEmployerCostSen,
    ): string {
        return hash('sha256', implode('|', [
            $basicSalarySen,
            number_format($prorateRatio, 4, '.', ''),
            $totalAllowancesSen,
            $overtimeSen,
            $grossSalarySen,
            $totalDeductionsSen,
            $netSalarySen,
            $totalEmployerCostSen,
        ]));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * @return BelongsTo<PayrollRun, $this>
     */
    public function payrollRun(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class);
    }

    /**
     * @return BelongsTo<Employment, $this>
     */
    public function employment(): BelongsTo
    {
        return $this->belongsTo(Employment::class);
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return HasMany<PayrollItemLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PayrollItemLine::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<PayrollItemLine, $this>
     */
    public function earningLines(): HasMany
    {
        return $this->lines()->where('type', PayrollLineType::Earning->value);
    }

    /**
     * @return HasMany<PayrollItemLine, $this>
     */
    public function deductionLines(): HasMany
    {
        return $this->lines()->where('type', PayrollLineType::Deduction->value);
    }

    /**
     * @return HasMany<PayrollItemLine, $this>
     */
    public function employerLines(): HasMany
    {
        return $this->lines()->where('type', PayrollLineType::Employer->value);
    }
}
