<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\HalfDayPeriod;
use App\Enums\LeaveStatus;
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
 * @property int $leave_type_id
 * @property Carbon $start_date
 * @property Carbon $end_date
 * @property bool $is_half_day
 * @property HalfDayPeriod|null $half_day_period
 * @property float $days_count
 * @property string $reason
 * @property string|null $supporting_document_path
 * @property string $supporting_document_disk
 * @property LeaveStatus $status
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $decision_notes
 * @property Carbon $applied_at
 * @property-read Branch $branch
 * @property-read Employment $employment
 * @property-read Employee $employee
 * @property-read LeaveType $leaveType
 * @property-read User|null $reviewer
 */
class LeaveApplication extends Model
{
    use BelongsToBranch, HasAuditColumns, LogsActivity, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'employment_id',
        'employee_id',
        'leave_type_id',
        'start_date',
        'end_date',
        'is_half_day',
        'half_day_period',
        'days_count',
        'reason',
        'supporting_document_path',
        'supporting_document_disk',
        'status',
        'reviewed_by',
        'reviewed_at',
        'decision_notes',
        'applied_at',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'is_half_day' => 'boolean',
            'half_day_period' => HalfDayPeriod::class,
            'days_count' => 'float',
            'status' => LeaveStatus::class,
            'reviewed_at' => 'datetime',
            'applied_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['leave_type_id', 'start_date', 'end_date', 'days_count', 'status', 'reviewed_by', 'decision_notes'])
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
     * @return BelongsTo<LeaveType, $this>
     */
    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
