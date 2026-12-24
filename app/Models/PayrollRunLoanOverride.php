<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LoanOverrideAction;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\HasAuditColumns;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $payroll_run_id
 * @property int $employee_deduction_id
 * @property LoanOverrideAction $action
 * @property int|null $override_amount_sen
 * @property string|null $notes
 * @property-read PayrollRun $payrollRun
 * @property-read EmployeeDeduction $employeeDeduction
 */
class PayrollRunLoanOverride extends Model
{
    use BelongsToBranch, HasAuditColumns;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'payroll_run_id',
        'employee_deduction_id',
        'action',
        'override_amount_sen',
        'notes',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => LoanOverrideAction::class,
            'override_amount_sen' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<PayrollRun, $this>
     */
    public function payrollRun(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class);
    }

    /**
     * @return BelongsTo<EmployeeDeduction, $this>
     */
    public function employeeDeduction(): BelongsTo
    {
        return $this->belongsTo(EmployeeDeduction::class);
    }
}
