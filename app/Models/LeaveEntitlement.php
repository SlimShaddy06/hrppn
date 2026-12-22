<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\HasAuditColumns;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $employment_id
 * @property int $leave_type_id
 * @property int $year
 * @property float $entitled_days
 * @property float $carried_forward_days
 * @property float $adjusted_days
 * @property float $used_days
 * @property float $pending_days
 * @property bool $is_assigned
 * @property-read float $available_days
 * @property-read Employment $employment
 * @property-read LeaveType $leaveType
 */
class LeaveEntitlement extends Model
{
    use BelongsToBranch, HasAuditColumns, LogsActivity;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'employment_id',
        'leave_type_id',
        'year',
        'entitled_days',
        'carried_forward_days',
        'adjusted_days',
        'used_days',
        'pending_days',
        'is_assigned',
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
            'entitled_days' => 'float',
            'carried_forward_days' => 'float',
            'adjusted_days' => 'float',
            'used_days' => 'float',
            'pending_days' => 'float',
            'is_assigned' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['entitled_days', 'carried_forward_days', 'adjusted_days', 'used_days', 'pending_days'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return Attribute<float, never>
     */
    protected function availableDays(): Attribute
    {
        return Attribute::get(fn (): float => round(
            $this->entitled_days
            + $this->carried_forward_days
            + $this->adjusted_days
            - $this->used_days
            - $this->pending_days,
            1
        ));
    }

    /**
     * Annual Leave (AL) is always visible to staff; other leave types appear only when assigned by admin.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVisibleToEmployee(Builder $query): Builder
    {
        return $query->where(function (Builder $q): void {
            $q->where('is_assigned', true)
                ->orWhereHas('leaveType', fn (Builder $lt): Builder => $lt->where('code', 'AL'));
        });
    }

    /**
     * @return BelongsTo<Employment, $this>
     */
    public function employment(): BelongsTo
    {
        return $this->belongsTo(Employment::class);
    }

    /**
     * @return BelongsTo<LeaveType, $this>
     */
    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }

    /**
     * @return HasMany<LeaveBalanceAdjustment, $this>
     */
    public function adjustments(): HasMany
    {
        return $this->hasMany(LeaveBalanceAdjustment::class)->latest();
    }
}
