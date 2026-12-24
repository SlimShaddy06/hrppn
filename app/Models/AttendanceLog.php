<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AttendanceNoteCategory;
use App\Enums\AttendanceStatus;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\HasAuditColumns;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $employment_id
 * @property int $employee_id
 * @property Carbon $work_date
 * @property Carbon|null $clock_in_at
 * @property Carbon|null $clock_out_at
 * @property float|null $clock_in_lat
 * @property float|null $clock_in_lng
 * @property float|null $clock_out_lat
 * @property float|null $clock_out_lng
 * @property string|null $clock_in_location
 * @property string|null $clock_out_location
 * @property int|null $clock_in_distance_m
 * @property bool $is_within_geofence
 * @property string|null $selfie_path
 * @property string $selfie_disk
 * @property string $source
 * @property AttendanceStatus $status
 * @property int $late_minutes
 * @property int $early_leave_minutes
 * @property AttendanceNoteCategory|null $note_category
 * @property string|null $destination
 * @property string|null $notes
 * @property-read Branch $branch
 * @property-read Employment $employment
 * @property-read Employee $employee
 */
class AttendanceLog extends Model
{
    use BelongsToBranch, HasAuditColumns, LogsActivity;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'employment_id',
        'employee_id',
        'work_date',
        'clock_in_at',
        'clock_out_at',
        'clock_in_lat',
        'clock_in_lng',
        'clock_out_lat',
        'clock_out_lng',
        'clock_in_location',
        'clock_out_location',
        'clock_in_distance_m',
        'is_within_geofence',
        'selfie_path',
        'selfie_disk',
        'source',
        'status',
        'late_minutes',
        'early_leave_minutes',
        'note_category',
        'destination',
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
            'work_date' => 'date',
            'clock_in_at' => 'datetime',
            'clock_out_at' => 'datetime',
            'clock_in_lat' => 'float',
            'clock_in_lng' => 'float',
            'clock_out_lat' => 'float',
            'clock_out_lng' => 'float',
            'clock_in_distance_m' => 'integer',
            'is_within_geofence' => 'boolean',
            'status' => AttendanceStatus::class,
            'late_minutes' => 'integer',
            'early_leave_minutes' => 'integer',
            'note_category' => AttendanceNoteCategory::class,
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['work_date', 'clock_in_at', 'clock_out_at', 'status', 'late_minutes', 'early_leave_minutes', 'note_category', 'destination', 'notes'])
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
}
