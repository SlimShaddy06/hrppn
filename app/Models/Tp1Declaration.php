<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Tp1Status;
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
 * @property int $user_id
 * @property int $year
 * @property int $medical_parents_sen
 * @property int $disabled_equipment_sen
 * @property int $education_fees_sen
 * @property int $lifestyle_sen
 * @property int $life_insurance_sen
 * @property int $medical_insurance_sen
 * @property int $sspn_sen
 * @property int $other_relief_sen
 * @property int $total_relief_sen
 * @property string|null $notes
 * @property Tp1Status $status
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $decision_notes
 * @property-read Employment $employment
 * @property-read Employee $employee
 * @property-read User $user
 * @property-read User|null $reviewer
 */
class Tp1Declaration extends Model
{
    use BelongsToBranch, HasAuditColumns, LogsActivity;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'employment_id',
        'employee_id',
        'user_id',
        'year',
        'medical_parents_sen',
        'disabled_equipment_sen',
        'education_fees_sen',
        'lifestyle_sen',
        'life_insurance_sen',
        'medical_insurance_sen',
        'sspn_sen',
        'other_relief_sen',
        'total_relief_sen',
        'notes',
        'status',
        'reviewed_by',
        'reviewed_at',
        'decision_notes',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'medical_parents_sen' => 'integer',
            'disabled_equipment_sen' => 'integer',
            'education_fees_sen' => 'integer',
            'lifestyle_sen' => 'integer',
            'life_insurance_sen' => 'integer',
            'medical_insurance_sen' => 'integer',
            'sspn_sen' => 'integer',
            'other_relief_sen' => 'integer',
            'total_relief_sen' => 'integer',
            'status' => Tp1Status::class,
            'reviewed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $declaration): void {
            $declaration->total_relief_sen = $declaration->medical_parents_sen
                + $declaration->disabled_equipment_sen
                + $declaration->education_fees_sen
                + $declaration->lifestyle_sen
                + $declaration->life_insurance_sen
                + $declaration->medical_insurance_sen
                + $declaration->sspn_sen
                + $declaration->other_relief_sen;
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['year', 'total_relief_sen', 'status', 'reviewed_by', 'decision_notes'])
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
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
