<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DisciplinaryActionType;
use App\Enums\DisciplinaryCategory;
use App\Enums\DisciplinarySeverity;
use App\Enums\DisciplinaryStatus;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\HasAuditColumns;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $employee_id
 * @property int $employment_id
 * @property string|null $case_no
 * @property Carbon $incident_date
 * @property Carbon|null $reported_date
 * @property DisciplinaryCategory $category
 * @property DisciplinaryActionType $action_type
 * @property DisciplinarySeverity $severity
 * @property string $title
 * @property string|null $description
 * @property string|null $resolution_notes
 * @property DisciplinaryStatus $status
 * @property Carbon|null $resolved_at
 * @property string|null $attachment_path
 * @property string $attachment_disk
 */
class EmployeeDisciplinaryRecord extends Model
{
    use BelongsToBranch, HasAuditColumns, LogsActivity, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'employee_id',
        'employment_id',
        'case_no',
        'incident_date',
        'reported_date',
        'category',
        'action_type',
        'severity',
        'title',
        'description',
        'resolution_notes',
        'status',
        'resolved_at',
        'attachment_path',
        'attachment_disk',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => DisciplinaryCategory::class,
            'action_type' => DisciplinaryActionType::class,
            'severity' => DisciplinarySeverity::class,
            'status' => DisciplinaryStatus::class,
            'incident_date' => 'date',
            'reported_date' => 'date',
            'resolved_at' => 'date',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['case_no', 'category', 'action_type', 'severity', 'title', 'status', 'resolved_at'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<Employment, $this>
     */
    public function employment(): BelongsTo
    {
        return $this->belongsTo(Employment::class);
    }

    public function getSignedDownloadUrl(int $minutes = 15): ?string
    {
        if (blank($this->attachment_path)) {
            return null;
        }

        return URL::temporarySignedRoute(
            'employee-disciplinary.download',
            now()->addMinutes($minutes),
            ['record' => $this->getKey()],
        );
    }
}
