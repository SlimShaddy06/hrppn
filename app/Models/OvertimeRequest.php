<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OvertimeDayType;
use App\Enums\OvertimeStatus;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\HasAuditColumns;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $employment_id
 * @property int $employee_id
 * @property Carbon $work_date
 * @property OvertimeDayType $day_type
 * @property float $hours
 * @property int $hourly_rate_sen
 * @property int $multiplier_bps
 * @property int $calculated_amount_sen
 * @property string $reason
 * @property OvertimeStatus $status
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $decision_notes
 * @property int|null $payroll_run_id
 * @property-read Branch $branch
 * @property-read Employment $employment
 * @property-read Employee $employee
 * @property-read User|null $reviewer
 */
class OvertimeRequest extends Model
{
    use BelongsToBranch, HasAuditColumns, LogsActivity, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'employment_id',
        'employee_id',
        'work_date',
        'day_type',
        'hours',
        'hourly_rate_sen',
        'multiplier_bps',
        'calculated_amount_sen',
        'reason',
        'status',
        'reviewed_by',
        'reviewed_at',
        'decision_notes',
        'payroll_run_id',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'day_type' => OvertimeDayType::class,
            'hours' => 'float',
            'hourly_rate_sen' => 'integer',
            'multiplier_bps' => 'integer',
            'calculated_amount_sen' => 'integer',
            'status' => OvertimeStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['work_date', 'day_type', 'hours', 'calculated_amount_sen', 'status', 'reviewed_by', 'payroll_run_id'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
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
}
