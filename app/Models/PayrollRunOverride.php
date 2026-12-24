<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\HasAuditColumns;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $payroll_run_id
 * @property int $employment_id
 * @property bool $is_excluded
 * @property int|null $override_basic_salary_sen
 * @property float|null $override_unpaid_leave_days
 * @property string|null $notes
 * @property-read PayrollRun $payrollRun
 * @property-read Employment $employment
 */
class PayrollRunOverride extends Model
{
    use BelongsToBranch, HasAuditColumns;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'payroll_run_id',
        'employment_id',
        'is_excluded',
        'override_basic_salary_sen',
        'override_unpaid_leave_days',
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
            'is_excluded' => 'boolean',
            'override_basic_salary_sen' => 'integer',
            'override_unpaid_leave_days' => 'float',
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
     * @return BelongsTo<Employment, $this>
     */
    public function employment(): BelongsTo
    {
        return $this->belongsTo(Employment::class);
    }
}
