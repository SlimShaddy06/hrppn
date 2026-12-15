<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TrainingStatus;
use App\Enums\TrainingType;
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
 * @property string $title
 * @property string|null $provider
 * @property string|null $certificate_no
 * @property TrainingType $training_type
 * @property Carbon|null $start_date
 * @property Carbon|null $end_date
 * @property float|null $duration_hours
 * @property int $cost_sen
 * @property TrainingStatus $status
 * @property Carbon|null $expires_at
 * @property string|null $certificate_path
 * @property string $certificate_disk
 * @property string|null $original_filename
 * @property string|null $notes
 */
class EmployeeTraining extends Model
{
    use BelongsToBranch, HasAuditColumns, LogsActivity, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'employee_id',
        'employment_id',
        'title',
        'provider',
        'certificate_no',
        'training_type',
        'start_date',
        'end_date',
        'duration_hours',
        'cost_sen',
        'status',
        'expires_at',
        'certificate_path',
        'certificate_disk',
        'original_filename',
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
            'training_type' => TrainingType::class,
            'status' => TrainingStatus::class,
            'start_date' => 'date',
            'end_date' => 'date',
            'expires_at' => 'date',
            'duration_hours' => 'float',
            'cost_sen' => 'integer',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['title', 'provider', 'certificate_no', 'training_type', 'status', 'start_date', 'end_date'])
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
        if (blank($this->certificate_path)) {
            return null;
        }

        return URL::temporarySignedRoute(
            'employee-trainings.download',
            now()->addMinutes($minutes),
            ['training' => $this->getKey()],
        );
    }
}
