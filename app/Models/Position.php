<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EmploymentStatus;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\HasAuditColumns;
use App\Models\Concerns\HasLocalizedName;
use Database\Factories\PositionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property int $branch_id
 * @property int|null $department_id
 * @property int|null $grade_id
 * @property string $code
 * @property string $name_ms
 * @property string $name_en
 * @property int $approved_headcount
 * @property bool $is_active
 * @property-read string $localized_name
 */
class Position extends Model
{
    /** @use HasFactory<PositionFactory> */
    use BelongsToBranch, HasAuditColumns, HasFactory, HasLocalizedName, LogsActivity, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'department_id',
        'grade_id',
        'code',
        'name_ms',
        'name_en',
        'approved_headcount',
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
            'approved_headcount' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return BelongsTo<Grade, $this>
     */
    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    /**
     * @return HasMany<Employment, $this>
     */
    public function employments(): HasMany
    {
        return $this->hasMany(Employment::class);
    }

    public function filledHeadcount(): int
    {
        return $this->employments()
            ->where('is_archived', false)
            ->where('status', EmploymentStatus::Active->value)
            ->count();
    }

    public function vacancyCount(): int
    {
        return max(0, $this->approved_headcount - $this->filledHeadcount());
    }
}
