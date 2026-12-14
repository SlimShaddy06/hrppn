<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\HasAuditColumns;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $leave_type_id
 * @property int|null $employment_type_id
 * @property int $min_service_years
 * @property int|null $max_service_years
 * @property float $annual_days
 * @property bool $prorate_new_joiner
 * @property bool $is_active
 * @property-read LeaveType $leaveType
 * @property-read EmploymentType|null $employmentType
 */
class LeavePolicy extends Model
{
    use BelongsToBranch, HasAuditColumns, LogsActivity, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'leave_type_id',
        'employment_type_id',
        'min_service_years',
        'max_service_years',
        'annual_days',
        'prorate_new_joiner',
        'is_active',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'min_service_years' => 'integer',
            'max_service_years' => 'integer',
            'annual_days' => 'float',
            'prorate_new_joiner' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['leave_type_id', 'employment_type_id', 'min_service_years', 'max_service_years', 'annual_days', 'is_active'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<LeaveType, $this>
     */
    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }

    /**
     * @return BelongsTo<EmploymentType, $this>
     */
    public function employmentType(): BelongsTo
    {
        return $this->belongsTo(EmploymentType::class);
    }
}
