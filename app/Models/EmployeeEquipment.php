<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EquipmentCategory;
use App\Enums\EquipmentCondition;
use App\Enums\EquipmentStatus;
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
 * @property int $employee_id
 * @property int $employment_id
 * @property string|null $asset_code
 * @property string $name
 * @property EquipmentCategory $category
 * @property string|null $brand_model
 * @property string|null $serial_no
 * @property Carbon $assigned_at
 * @property Carbon|null $returned_at
 * @property EquipmentCondition $condition_on_issue
 * @property EquipmentCondition|null $condition_on_return
 * @property EquipmentStatus $status
 * @property string|null $notes
 */
class EmployeeEquipment extends Model
{
    use BelongsToBranch, HasAuditColumns, LogsActivity, SoftDeletes;

    protected $table = 'employee_equipments';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'employee_id',
        'employment_id',
        'asset_code',
        'name',
        'category',
        'brand_model',
        'serial_no',
        'assigned_at',
        'returned_at',
        'condition_on_issue',
        'condition_on_return',
        'status',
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
            'category' => EquipmentCategory::class,
            'condition_on_issue' => EquipmentCondition::class,
            'condition_on_return' => EquipmentCondition::class,
            'status' => EquipmentStatus::class,
            'assigned_at' => 'date',
            'returned_at' => 'date',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['asset_code', 'name', 'category', 'serial_no', 'status', 'assigned_at', 'returned_at'])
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
}
