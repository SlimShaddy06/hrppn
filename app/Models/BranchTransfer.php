<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TransferStatus;
use App\Support\BranchContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property int $employee_id
 * @property int $from_employment_id
 * @property int $from_branch_id
 * @property int $to_branch_id
 * @property int|null $to_employment_id
 * @property int|null $new_department_id
 * @property int|null $new_position_id
 * @property Carbon $effective_date
 * @property string|null $reason
 * @property TransferStatus $status
 * @property int|null $requested_by
 * @property int|null $approved_by
 * @property Carbon|null $approved_at
 * @property string|null $decision_notes
 * @property-read Employee $employee
 * @property-read Employment $fromEmployment
 * @property-read Branch $fromBranch
 * @property-read Branch $toBranch
 */
class BranchTransfer extends Model
{
    use LogsActivity;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'employee_id',
        'from_employment_id',
        'from_branch_id',
        'to_branch_id',
        'to_employment_id',
        'new_department_id',
        'new_position_id',
        'effective_date',
        'reason',
        'status',
        'requested_by',
        'approved_by',
        'approved_at',
        'decision_notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'effective_date' => 'date',
            'status' => TransferStatus::class,
            'approved_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('branch', function (Builder $builder): void {
            $branchId = app(BranchContext::class)->id();

            if ($branchId !== null) {
                $builder->where(function (Builder $query) use ($branchId): void {
                    $query->where('from_branch_id', $branchId)
                        ->orWhere('to_branch_id', $branchId);
                });
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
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
    public function fromEmployment(): BelongsTo
    {
        return $this->belongsTo(Employment::class, 'from_employment_id');
    }

    /**
     * @return BelongsTo<Employment, $this>
     */
    public function toEmployment(): BelongsTo
    {
        return $this->belongsTo(Employment::class, 'to_employment_id');
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function fromBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'from_branch_id');
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function toBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'to_branch_id');
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function newDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'new_department_id');
    }

    /**
     * @return BelongsTo<Position, $this>
     */
    public function newPosition(): BelongsTo
    {
        return $this->belongsTo(Position::class, 'new_position_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
